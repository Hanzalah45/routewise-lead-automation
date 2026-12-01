<?php

namespace App\Services\Connectors;

use App\Models\Connector;
use App\Models\ConnectorDelivery;
use App\Models\Lead;
use App\Services\Crm\CrmPermanentException;
use App\Services\Crm\CrmTransientException;
use App\Support\Say;

/**
 * Copies each saved lead to the workspace's own tools, one delivery per lead and tool, with a log and retries.
 *  - A copy never blocks or breaks saving the lead: it is queued, and delivered by the scheduler.
 *  - Tried up to 5 times with growing waits; after that it stops and says why ("Needs attention"). A person can send it again.
 *  - A person who asked for erasure is never copied. Leads without consent never reach this point (they are held, not saved).
 */
class ConnectorPush
{
    public const MAX_ATTEMPTS = 5;
    public const BACKOFF_MINUTES = [1, 5, 30, 120];   // wait before attempt 2, 3, 4, 5

    public static function adapter(string $kind): Adapter
    {
        return match ($kind) {
            'hubspot' => app(HubSpotAdapter::class),
            'pipedrive' => app(PipedriveAdapter::class),
            'webhook' => app(WebhookAdapter::class),
            default => throw new \InvalidArgumentException("Unknown connector kind {$kind}."),
        };
    }

    /** Queues a copy of this lead for every active connector. Safe to call again: a lead is queued once per connector. */
    public function enqueue(Lead $lead): int
    {
        if ($lead->erased_at !== null || $lead->status !== Lead::STATUS_SYNCED) {
            return 0;
        }
        $n = 0;
        Connector::where('active', true)->get()->each(function (Connector $c) use ($lead, &$n) {
            $d = ConnectorDelivery::firstOrCreate(['connector_id' => $c->id, 'lead_id' => $lead->id], ['status' => 'pending', 'next_attempt_at' => now()]);
            $n += $d->wasRecentlyCreated ? 1 : 0;
        });

        return $n;
    }

    /** Delivers what is due. Run by the scheduler inside one workspace. @return int deliveries attempted */
    public function runDue(int $limit = 50): int
    {
        $due = ConnectorDelivery::with(['connector', 'lead'])
            ->where(fn ($q) => $q->where('status', 'pending')->where('next_attempt_at', '<=', now())
                ->orWhere(fn ($w) => $w->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))))   // a crashed attempt is picked up again
            ->orderBy('next_attempt_at')->limit($limit)->get();
        $n = 0;
        foreach ($due as $d) {
            $n += $this->attempt($d) ? 1 : 0;
        }

        return $n;
    }

    /** A person pressed "Send again": a fresh set of attempts, tried straight away. */
    public function retry(ConnectorDelivery $d): ConnectorDelivery
    {
        $d->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(), 'error' => null]);
        $this->attempt($d->load(['connector', 'lead']));

        return $d->refresh();
    }

    private function attempt(ConnectorDelivery $d): bool
    {
        $connector = $d->connector;
        $lead = $d->lead;
        if (! $connector || ! $lead) {
            return false;
        }
        // Claim it, so two workers never send the same copy.
        // Only one worker can win: a row that is already being sent (and not stale) cannot be claimed again, so a copy is never sent twice.
        $claimed = ConnectorDelivery::whereKey($d->id)->where(fn ($q) => $q->where('status', 'pending')
            ->orWhere(fn ($w) => $w->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))))->update(['status' => 'sending', 'updated_at' => now()]);
        if (! $claimed) {
            return false;
        }
        $d->forceFill(['status' => 'sending'])->syncOriginal();   // the row in memory now matches the claimed row, so later updates are really written
        if (! $connector->active) {
            $d->update(['status' => 'pending', 'next_attempt_at' => now()->addHour()]);

            return false;
        }
        if ($lead->erased_at !== null) {
            $d->update(['status' => 'skipped', 'error' => 'This person asked for their data to be erased, so nothing was sent.']);

            return false;
        }

        $attempts = $d->attempts + 1;
        try {
            $externalId = self::adapter($connector->kind)->push($lead, $connector->secrets());
        } catch (CrmTransientException $e) {
            $this->failed($d, $connector, $lead, $attempts, $e->getMessage(), $e->status, $e->retryAfter, false);

            return true;
        } catch (CrmPermanentException $e) {
            $this->failed($d, $connector, $lead, $attempts, $e->getMessage(), $e->status, null, true);

            return true;
        } catch (\Throwable $e) {
            report($e);
            $this->failed($d, $connector, $lead, $attempts, 'Unexpected problem: '.mb_substr($e->getMessage(), 0, 120), null, null, false);

            return true;
        }

        $d->update(['status' => 'sent', 'attempts' => $attempts, 'delivered_at' => now(), 'external_id' => mb_substr($externalId, 0, 120), 'error' => null, 'http_status' => 200, 'next_attempt_at' => null]);
        $connector->forceFill(['last_ok_at' => now(), 'last_error' => null, 'last_error_at' => null])->saveQuietly();
        $lead->record('connector_sent', Say::t('A copy was sent to :name (:label).', ['name' => $connector->name, 'label' => $connector->label()], ['label']), ['connector' => $connector->uuid]);

        return true;
    }

    private function failed(ConnectorDelivery $d, Connector $c, Lead $lead, int $attempts, string $why, ?int $status, ?int $retryAfter, bool $permanent): void
    {
        $why = mb_substr($why, 0, 240);
        $c->forceFill(['last_error' => $why, 'last_error_at' => now()])->saveQuietly();
        if ($permanent || $attempts >= self::MAX_ATTEMPTS) {
            $d->update(['status' => 'dead', 'attempts' => $attempts, 'error' => $why, 'http_status' => $status, 'next_attempt_at' => null]);
            $lead->record('connector_failed', Say::t('The copy to :name (:label) did not go through: :why', ['name' => $c->name, 'label' => $c->label(), 'why' => $why], ['label']), ['connector' => $c->uuid]);

            return;
        }
        $wait = max(self::BACKOFF_MINUTES[$attempts - 1] * 60, $retryAfter ?? 0);
        $d->update(['status' => 'pending', 'attempts' => $attempts, 'error' => $why, 'http_status' => $status, 'next_attempt_at' => now()->addSeconds($wait)]);
    }
}
