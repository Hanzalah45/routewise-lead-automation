<?php

namespace App\Services\Messaging;

use App\Models\Lead;

/** Sends one message to a lead. Adapters: SimulatedChannel (default, records only) and WhatsAppCloudChannel. */
interface MessageChannel
{
    /**
     * @param  string  $kind  auto (first instant reply), manual (an agent)
     * @return array{status:string,external_id:?string,error:?string}  status is recorded (simulated), sent or failed
     */
    public function send(Lead $lead, string $body, string $kind): array;

    public function name(): string;

    /** True when nothing leaves this application. */
    public function isSimulated(): bool;
}
