<?php

namespace App\Services\Messaging;

use App\Models\Lead;
use Illuminate\Support\Str;

/** The default. The message is recorded in the lead's conversation and shown as simulated; nothing is sent anywhere. */
class SimulatedChannel implements MessageChannel
{
    public function send(Lead $lead, string $body, string $kind): array
    {
        return ['status' => 'recorded', 'external_id' => 'sim_'.Str::lower(Str::random(12)), 'error' => null];
    }

    public function name(): string
    {
        return 'WhatsApp (simulated)';
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
