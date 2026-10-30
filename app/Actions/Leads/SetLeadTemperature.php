<?php

namespace App\Actions\Leads;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;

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
            ? "{$actor->name} set the temperature to ".ucfirst($temperature).' ('.($before ? 'was '.ucfirst($before) : 'was not set').', calculated tier '.ucfirst($lead->tier).').'.($reason ? " Reason: {$reason}" : '')
            : "{$actor->name} removed the manual temperature ({$before} before). The calculated tier ".ucfirst($lead->tier).' shows again.';
        $lead->record('temperature_set', $message, ['from' => $before, 'to' => $temperature, 'calculated_tier' => $lead->tier, 'by' => $actor->id]);
        AuditLog::record('lead.temperature_set', $actor, $lead, ['from' => $before, 'to' => $temperature]);

        return $lead;
    }
}
