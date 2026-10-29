<?php

namespace App\Services\Automation;

use App\Actions\Crm\AddActivity;
use App\Actions\Crm\MoveDeal;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\PipelineStage;
use Illuminate\Database\Eloquent\Model;

/**
 * The only things an automation can do, and all of them stay inside this workspace's own CRM: no outside HTTP call, no email, no
 * message to a customer. That is deliberate: an automation can be wrong, so what it can break is kept small and visible.
 */
class ActionExecutor
{
    public function __construct(private readonly AddActivity $activities, private readonly MoveDeal $move) {}

    /** @param  array<string,mixed>  $action
     * @return array{status:string,message:string} */
    public function run(array $action, Model $subject): array
    {
        [$contact, $deal] = $this->records($subject);
        $type = $action['type'];

        return match ($type) {
            'create_task' => $this->activity($contact, $deal, 'task', (string) $action['body'], now()->addHours(max(1, (int) ($action['due_in_hours'] ?? 24)))->toDateTimeString()),
            'add_note' => $this->activity($contact, $deal, 'note', (string) $action['body']),
            'assign_owner' => $this->assignOwner($contact, $deal, (int) $action['owner_id']),
            'move_deal_stage' => $this->moveDeal($deal, (int) $action['stage_id']),
            default => ['status' => 'failed', 'message' => "Unknown action \"{$type}\"."],
        };
    }

    /** @return array{0:?Contact,1:?Deal} */
    private function records(Model $subject): array
    {
        if ($subject instanceof Deal) {
            return [$subject->contact, $subject];
        }
        if ($subject instanceof Lead) {
            return [
                $subject->crm_contact_id ? Contact::where('uuid', $subject->crm_contact_id)->first() : null,
                $subject->crm_deal_id ? Deal::where('uuid', $subject->crm_deal_id)->first() : null,
            ];
        }

        return [null, null];
    }

    private function activity(?Contact $contact, ?Deal $deal, string $kind, string $body, ?string $dueAt = null): array
    {
        $target = $deal ?? $contact;
        if (! $target) {
            return ['status' => 'skipped', 'message' => 'There is no contact or deal in your CRM for this record.'];
        }
        $this->activities->handle($target, null, ['kind' => $kind, 'body' => $body, 'due_at' => $dueAt]);

        return ['status' => 'ok', 'message' => $kind === 'task' ? 'Task created.' : 'Note added.'];
    }

    private function assignOwner(?Contact $contact, ?Deal $deal, int $ownerId): array
    {
        $owner = Owner::find($ownerId);
        if (! $owner) {
            return ['status' => 'failed', 'message' => 'The owner no longer exists.'];
        }
        if (! $contact && ! $deal) {
            return ['status' => 'skipped', 'message' => 'There is no contact or deal in your CRM for this record.'];
        }
        $contact?->update(['owner_id' => $owner->id]);
        $deal?->update(['owner_id' => $owner->id]);

        return ['status' => 'ok', 'message' => "Assigned to {$owner->name}."];
    }

    private function moveDeal(?Deal $deal, int $stageId): array
    {
        $stage = PipelineStage::find($stageId);
        if (! $stage) {
            return ['status' => 'failed', 'message' => 'The stage no longer exists.'];
        }
        if (! $deal) {
            return ['status' => 'skipped', 'message' => 'There is no deal in your CRM for this record.'];
        }
        if ($stage->pipeline_id !== $deal->pipeline_id) {
            return ['status' => 'failed', 'message' => 'The stage belongs to a different pipeline.'];
        }
        $this->move->handle($deal, $stage, null);

        return ['status' => 'ok', 'message' => "Moved to {$stage->name}."];
    }
}
