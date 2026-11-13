<?php

namespace Tests\Support;

use App\Models\Lead;
use App\Services\Messaging\MessageChannel;

/** A WhatsApp channel that accepts every message, so a test can check what happens when a message really goes out (the default simulated channel only records). */
trait BindsSentWhatsApp
{
    protected function bindSentWhatsApp(): void
    {
        $this->app->bind(MessageChannel::class, fn () => new class implements MessageChannel {
            public function send(Lead $lead, string $body, string $kind): array
            {
                return ['status' => 'sent', 'external_id' => 'wamid.'.uniqid(), 'error' => null];
            }

            public function name(): string
            {
                return 'test channel';
            }

            public function isSimulated(): bool
            {
                return false;
            }
        });
    }
}
