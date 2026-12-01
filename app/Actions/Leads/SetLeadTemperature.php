<?php

namespace App\Actions\Leads;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use App\Support\Say;

/**
 * A person labels a lead Hot, Warm or Cold. This never touches the score or the calculated tier, and a later re-score never
 * touches this label. Who, when, why and what it replaced are recorded on the lead and in the audit log.
 */
class SetLeadTemperature
{
    public function handle(Lead $lead, ?string $temperature, ?string $reason, User $actor): Lead
    {
        $reason = filled($reason) ? trim((string) $reason) : null;
        $before = $lead->temperature;
        if ($before === $temperature) {
            return $lead;
        }

        $lead->update([
            'temperature' => $temperature, 'temperature_set_by' => $temperature ? $actor->id : null,
            'temperature_set_at' => $temperature ? now() : null, 'temperature_reason' => $temperature ? $reason : null,
        ]);

        $message = $temperature
            ? ($before
                ? Say::t(':name set the temperature to :temperature (was :before, calculated tier :tier).', ['name' => $actor->name, 'temperature' => ucfirst($temperature), 'before' => ucfirst($before), 'tier' => ucfirst((string) $lead->tier)], words: ['temperature', 'before', 'tier'])
                : Say::t(':name set the temperature to :temperature (was not set, calculated tier :tier).', ['name' => $actor->name, 'temperature' => ucfirst($temperature), 'tier' => ucfirst((string) $lead->tier)], words: ['temperature', 'tier'])
            )->and($reason ? Say::t('Reason: :reason', ['reason' => $reason]) : null)
            : Say::t(':name removed the manual temperature (:before before). The calculated tier :tier shows again.', ['name' => $actor->name, 'before' => (string) $before, 'tier' => ucfirst((string) $lead->tier)], words: ['before', 'tier']);
        $lead->record('temperature_set', $message, ['from' => $before, 'to' => $temperature, 'calculated_tier' => $lead->tier, 'by' => $actor->id]);
        AuditLog::record('lead.temperature_set', $actor, $lead, ['from' => $before, 'to' => $temperature]);

        return $lead;
    }
}
