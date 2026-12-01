<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Automation extends Model
{
    use BelongsToWorkspace;

    public const MAX_CONDITIONS = 3;
    public const MAX_ACTIONS = 3;

    /** trigger => label */
    public const TRIGGERS = [
        'lead.synced' => 'A lead is saved to the CRM',
        'lead.escalated' => 'A lead misses its first-response deadline',
        'lead.replied' => 'A customer replies by WhatsApp or email',
        'lead.no_reply' => 'A customer has not replied for a number of hours after we wrote to them',
        'deal.stage_changed' => 'A deal moves to another stage',
    ];

    /** trigger => [field => label]; leads and deals expose different facts */
    public const FIELDS = [
        'lead' => ['tier' => 'Lead tier (hot, warm, cold)', 'score' => 'Lead score', 'country' => 'Country (two letters)', 'source' => 'Lead source (its short name)', 'hours_waiting' => 'Hours since we last wrote to them (only for the "no reply" trigger)'],
        'deal' => ['stage_kind' => 'Stage type (open, won, lost)', 'stage_name' => 'Stage name', 'amount' => 'Amount (whole units)', 'currency' => 'Currency'],
    ];

    public const OPERATORS = ['eq' => 'is', 'neq' => 'is not', 'gte' => 'is at least', 'lte' => 'is at most'];

    public const ACTIONS = [
        'create_task' => 'Create a task',
        'add_note' => 'Add a note',
        'assign_owner' => 'Assign an owner',
        'move_deal_stage' => 'Move the deal to a stage',
    ];

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'conditions' => 'array', 'actions' => 'array'];
    }

    /** "lead" or "deal": what the trigger is about. */
    public static function subjectOf(string $trigger): string
    {
        return str_starts_with($trigger, 'deal.') ? 'deal' : 'lead';
    }

    /** One readable sentence for the list: "When X, if A and B: do C, then D." */
    public function summary(): string
    {
        $fields = Automation::FIELDS[self::subjectOf($this->trigger)] ?? [];
        $conditions = collect($this->conditions ?? [])->map(fn ($c) => lcfirst(trim(\Illuminate\Support\Str::before($fields[$c['field']] ?? $c['field'], '('))).' '.(self::OPERATORS[$c['op']] ?? $c['op']).' '.$c['value'])->implode(' and ');
        $actions = collect($this->actions ?? [])->map(fn ($a) => lcfirst(self::ACTIONS[$a['type']] ?? $a['type']))->implode(', then ');

        return 'When '.lcfirst(self::TRIGGERS[$this->trigger] ?? $this->trigger).($conditions ? ', and '.$conditions : '').': '.$actions.'.';
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class)->latest('id');
    }
}
