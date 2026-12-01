<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomField;
use App\Models\Lead;
use App\Services\Leads\CustomValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Settings > Your own fields: the details a workspace wants on every lead. Admins and owners define them; anyone who works a lead fills them in. */
class CustomFieldController extends Controller
{
    public function index(): View
    {
        return view('custom-fields.index', ['fields' => CustomField::orderBy('position')->orderBy('id')->get(), 'full' => CustomField::count() >= CustomField::MAX_PER_WORKSPACE]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (CustomField::count() >= CustomField::MAX_PER_WORKSPACE) {
            return back()->with('error', __('A workspace can have at most :max_per_workspace fields. Delete one you no longer use.', ['max_per_workspace' => CustomField::MAX_PER_WORKSPACE]));
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:40'],
            'kind' => ['required', Rule::in(array_keys(CustomField::KINDS))],
            'options' => ['nullable', 'string', 'max:2000'],
        ], ['kind.in' => __('Choose what kind of field it is.')], ['kind' => 'kind of field']);
        $name = $this->name($data['name']);
        $options = $this->options($data['kind'], (string) ($data['options'] ?? ''));

        $field = CustomField::create(['name' => $name, 'kind' => $data['kind'], 'options' => $options, 'position' => (int) CustomField::max('position') + 1]);
        AuditLog::record('custom_field.created', $request->user(), null, ['name' => $field->name, 'kind' => $field->kind]);

        return redirect()->route('custom-fields.index')->with('status', __('Field ":name" added. It now appears on every lead.', ['name' => $field->name]));
    }

    public function update(Request $request, CustomField $customField): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:40'], 'options' => ['nullable', 'string', 'max:2000']]);
        $name = $this->name($data['name'], $customField);
        $changes = ['name' => $name];
        if ($customField->kind === 'choice') {
            $options = $this->options('choice', (string) ($data['options'] ?? ''));
            $changes['options'] = $options;
        }
        $customField->update($changes);
        AuditLog::record('custom_field.updated', $request->user(), null, ['name' => $name]);

        return redirect()->route('custom-fields.index')->with('status', __('Field ":name" saved. Values already on leads are kept.', ['name' => $name]));
    }

    public function destroy(Request $request, CustomField $customField): RedirectResponse
    {
        $id = (string) $customField->id;
        $name = $customField->name;
        $cleared = 0;
        $elsewhere = ['contact' => 0, 'deal' => 0];
        DB::transaction(function () use ($customField, $id, &$cleared, &$elsewhere) {
            // The values on the leads go with the field: a deleted field must not keep its data behind.
            Lead::query()->whereNotNull('custom')->chunkById(500, function ($leads) use ($id, &$cleared) {
                foreach ($leads as $lead) {
                    $v = $lead->custom ?? [];
                    if (array_key_exists($id, $v)) {
                        unset($v[$id]);
                        $lead->forceFill(['custom' => $v === [] ? null : $v])->saveQuietly();
                        $cleared++;
                    }
                }
            });
            // The same field also lives on contacts and deals.
            foreach (['contact' => \App\Models\Contact::class, 'deal' => \App\Models\Deal::class] as $kind => $model) {
                $model::query()->whereNotNull('custom')->chunkById(500, function ($records) use ($id, $kind, &$elsewhere) {
                    foreach ($records as $record) {
                        $v = $record->custom ?? [];
                        if (array_key_exists($id, $v)) {
                            unset($v[$id]);
                            $record->forceFill(['custom' => $v === [] ? null : $v])->saveQuietly();
                            $elsewhere[$kind]++;
                        }
                    }
                });
            }
            $customField->delete();
        });
        AuditLog::record('custom_field.deleted', $request->user(), null, ['name' => $name, 'leads_cleared' => $cleared, 'contacts_cleared' => $elsewhere['contact'], 'deals_cleared' => $elsewhere['deal']]);

        $more = array_filter([$elsewhere['contact'] ? $elsewhere['contact'].($elsewhere['contact'] === 1 ? ' contact' : ' contacts') : null, $elsewhere['deal'] ? $elsewhere['deal'].($elsewhere['deal'] === 1 ? ' deal' : ' deals') : null]);

        return redirect()->route('custom-fields.index')->with('status', __('Field ":name" deleted and cleared from :what.', ['name' => $name, 'what' => trans_choice('{1} :count lead|[0,*] :count leads', $cleared, ['count' => $cleared]).($more ? ', '.implode(' '.__('and').' ', $more) : '')]));
    }

    private function name(string $raw, ?CustomField $except = null): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $raw));
        if (CustomField::whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($except, fn ($q) => $q->where('id', '!=', $except->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'You already have a field with this name.']);
        }

        return $name;
    }

    /** @return list<string>|null */
    private function options(string $kind, string $text): ?array
    {
        if ($kind !== 'choice') {
            return null;
        }
        [$options, $error] = CustomValues::options($text);
        if ($error) {
            throw ValidationException::withMessages(['options' => $error]);
        }

        return $options;
    }
}
