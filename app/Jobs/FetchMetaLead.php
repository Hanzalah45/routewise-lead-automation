<?php

namespace App\Jobs;

use App\Models\LeadSource;
use App\Services\Leads\Meta\MetaGraphException;
use App\Services\Leads\Meta\MetaLeadProcessor;
use App\Support\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Tries again to read a Facebook or Instagram lead after Meta was busy. Needs a queue worker; the first attempt is made while Meta's webhook is answered. */
class FetchMetaLead implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @param  array<string,mixed>  $event */
    public function __construct(public readonly int $sourceId, public readonly array $event, public readonly string $rawBody) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(MetaLeadProcessor $processor): void
    {
        $src = LeadSource::withoutGlobalScope('workspace')->with('workspace')->find($this->sourceId);
        if (! $src || ! $src->workspace) {
            return;
        }

        app(CurrentWorkspace::class)->runAs($src->workspace, function () use ($processor, $src) {
            try {
                $processor->handle($src, $this->event, $this->rawBody, null);
            } catch (MetaGraphException $e) {
                if ($this->attempts() >= $this->tries) {
                    $src->forceFill(['last_failed_at' => now()])->save();   // out of attempts: the connection watch tells the owner

                    return;
                }

                throw $e;   // the queue tries again later
            }
        });
    }
}
