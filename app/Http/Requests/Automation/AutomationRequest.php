<?php

namespace App\Http\Requests\Automation;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Models\Automation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AutomationRequest extends FormRequest
{
    use ScopesToWorkspace;

    /** Blank rows are what an unused form row posts; they are dropped before validation. */
    protected function prepareForValidation(): void
    {
        // Unused rows are dropped but the others keep their position, so an error always points at the row the person actually filled in.
        $conditions = collect($this->input('conditions', []))->filter(fn ($c) => is_array($c) && filled($c['field'] ?? null))->all();
        $actions = collect($this->input('actions', []))->filter(fn ($a) => is_array($a) && filled($a['type'] ?? null))->all();
        $this->merge(['conditions' => $conditions, 'actions' => $actions, 'enabled' => $this->boolean('enabled')]);
    }

    public function rules(): array
    {
        $trigger = (string) $this->input('trigger');
        $fields = array_keys(Automation::FIELDS[Automation::subjectOf($trigger)] ?? []);

        return [
            'name' => ['required', 'string', 'min:2', 'max:120', $this->uniqueInWorkspace('automations', 'name', $this->route('automation')?->id)],
            'trigger' => ['required', Rule::in(array_keys(Automation::TRIGGERS))],
            'enabled' => ['boolean'],
            'conditions' => ['array', 'max:'.Automation::MAX_CONDITIONS],
            'conditions.*.field' => ['required', Rule::in($fields)],
            'conditions.*.op' => ['required', Rule::in(array_keys(Automation::OPERATORS))],
            'conditions.*.value' => ['required', 'string', 'max:80'],
            'actions' => ['required', 'array', 'min:1', 'max:'.Automation::MAX_ACTIONS],
            'actions.*.type' => ['required', Rule::in(array_keys(Automation::ACTIONS))],
            'actions.*.body' => ['nullable', 'string', 'max:500'],
            'actions.*.due_in_hours' => ['nullable', 'integer', 'between:1,720'],
            'actions.*.owner_id' => ['nullable', $this->inWorkspace('owners')],
            'actions.*.stage_id' => ['nullable', $this->inWorkspace('pipeline_stages')],
        ];
    }

    /** Plain names for the numbered fields, so a message never says "actions.0.due in hours". */
    public function attributes(): array
    {
        $names = [];
        foreach (range(0, Automation::MAX_ACTIONS) as $i) {
            $n = $i + 1;
            $names["actions.{$i}.due_in_hours"] = "hours until due (action {$n})";
            $names["actions.{$i}.body"] = "text (action {$n})";
            $names["actions.{$i}.owner_id"] = "owner (action {$n})";
            $names["actions.{$i}.stage_id"] = "stage (action {$n})";
            $names["actions.{$i}.type"] = "action {$n}";
        }
        foreach (range(0, Automation::MAX_CONDITIONS) as $i) {
            $n = $i + 1;
            $names["conditions.{$i}.field"] = "fact (check {$n})";
            $names["conditions.{$i}.op"] = "comparison (check {$n})";
            $names["conditions.{$i}.value"] = "value (check {$n})";
        }

        return $names;
    }

    public function messages(): array
    {
        return ['name.unique' => __('You already have an automation with this name. Choose a different one.'), 'conditions.*.field.in' => __('That fact does not belong to this trigger. Lead facts go with the lead triggers and deal facts with the deal trigger.')];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            foreach ($this->input('conditions', []) as $i => $c) {
                if (in_array($c['op'] ?? '', ['gte', 'lte'], true) && ! is_numeric($c['value'] ?? null)) {
                    $v->errors()->add("conditions.{$i}.value", 'Use a number with "is at least" and "is at most".');
                }
            }
            $trigger = (string) $this->input('trigger');
            $waiting = collect($this->input('conditions', []))->filter(fn ($c) => ($c['field'] ?? '') === 'hours_waiting');
            if ($trigger === 'lead.no_reply') {
                $ok = $waiting->contains(fn ($c) => ($c['op'] ?? '') === 'gte' && is_numeric($c['value'] ?? null) && (float) $c['value'] >= 1 && (float) $c['value'] <= 720);
                if (! $ok) {
                    $v->errors()->add('conditions', 'For "no reply", add the check "Hours since we last wrote to them is at least" a number from 1 to 720. Without it this would run for every lead straight away.');
                }
            } elseif ($waiting->isNotEmpty()) {
                $v->errors()->add('conditions', '"Hours since we last wrote to them" only works with the "no reply" trigger.');
            }
            foreach ($this->input('actions', []) as $i => $a) {
                $type = $a['type'] ?? '';
                $missing = match ($type) {
                    'create_task', 'add_note' => blank($a['body'] ?? null) ? 'Action '.($i + 1).': write what the '.($type === 'create_task' ? 'task' : 'note').' says.' : null,
                    'assign_owner' => blank($a['owner_id'] ?? null) ? 'Action '.($i + 1).': choose an owner.' : null,
                    'move_deal_stage' => blank($a['stage_id'] ?? null) ? 'Action '.($i + 1).': choose a stage.' : null,
                    default => null,
                };
                if ($missing) {
                    $v->errors()->add("actions.{$i}.type", $missing);
                }
            }
        });
    }

    /** @return array{name:string,trigger:string,enabled:bool,conditions:list<array>,actions:list<array>} */
    public function automationAttributes(): array
    {
        $data = $this->validated();

        return [
            'name' => trim($data['name']), 'trigger' => $data['trigger'], 'enabled' => (bool) ($data['enabled'] ?? false),
            'conditions' => array_values(array_map(fn ($c) => ['field' => $c['field'], 'op' => $c['op'], 'value' => trim($c['value'])], $data['conditions'] ?? [])),
            'actions' => array_values(array_map(fn ($a) => match ($a['type']) {
                'create_task' => ['type' => 'create_task', 'body' => trim($a['body']), 'due_in_hours' => (int) ($a['due_in_hours'] ?? 24)],
                'add_note' => ['type' => 'add_note', 'body' => trim($a['body'])],
                'assign_owner' => ['type' => 'assign_owner', 'owner_id' => (int) $a['owner_id']],
                'move_deal_stage' => ['type' => 'move_deal_stage', 'stage_id' => (int) $a['stage_id']],
            }, $data['actions'])),
        ];
    }
}
