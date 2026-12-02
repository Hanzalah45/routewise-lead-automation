<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Closing several ticked leads at once with one reason. */
class BulkCloseTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->viewer = User::factory()->viewer()->create();
    }

    private function lead(string $first, array $o = []): Lead
    {
        $email = Str::slug($first.'-'.Str::random(4)).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Anderson', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function close(array $leads, string|array|null $reason = 'not_interested', ?User $as = null, array $extra = [])
    {
        return $this->actingAs($as ?? $this->member)->post('/leads/bulk-close', ['ids' => collect($leads)->pluck('uuid')->all(), 'reason' => $reason] + $extra);
    }

    public function test_ticked_leads_are_closed_with_one_reason_and_each_gets_a_history_line(): void
    {
        $a = $this->lead('Alma');
        $b = $this->lead('Boris');
        $done = $this->lead('Done', ['closed_at' => now(), 'closed_reason' => 'customer']);
        DB::table('follow_ups')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $a->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'note' => 'Call back', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        $page = $this->actingAs($this->member)->get('/leads/bulk-close?'.http_build_query(['ids' => [$a->uuid, $b->uuid, $done->uuid]]))->assertOk();
        $page->assertSee('Close 3 leads')->assertSee('Alma Anderson')->assertSee('1 of these is already closed');
        $this->assertNull($a->fresh()->closed_at, 'looking at the page changes nothing');

        $this->close([$a, $b, $done], 'not_interested', null, ['note' => 'Spring clean'])->assertRedirect('/leads/list')
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Closed 2 leads: Not interested') && str_contains($m, '1 was already closed'));

        foreach ([$a, $b] as $l) {
            $l = $l->fresh();
            $this->assertSame('not_interested', $l->closed_reason);
            $this->assertNotNull($l->closed_at);
            $this->assertTrue($l->events()->where('type', 'lead_closed')->where('message', 'like', '%Mona Member closed this lead: Not interested.%Spring clean%')->exists());
        }
        $this->assertSame('customer', $done->fresh()->closed_reason, 'an already closed lead keeps its own reason');
        $this->assertSame('cancelled', DB::table('follow_ups')->where('lead_id', $a->id)->value('status'));
        $log = AuditLog::where('action', 'leads.bulk_closed')->firstOrFail();
        $this->assertSame([2, 1, 'not_interested'], [$log->meta['closed'], $log->meta['already_closed'], $log->meta['reason']]);
    }

    public function test_a_reason_is_required_and_a_bad_one_changes_nothing(): void
    {
        $a = $this->lead('Alma');
        $this->close([$a], null)->assertSessionHasErrors('reason');
        $this->close([$a], 'made-up')->assertSessionHasErrors('reason');
        $this->close([$a], ['x'])->assertSessionHasErrors('reason');
        $this->close([$a], 'other', null, ['note' => str_repeat('x', 301)])->assertSessionHasErrors('note');
        $this->assertNull($a->fresh()->closed_at);
        $this->assertSame(0, AuditLog::where('action', 'leads.bulk_closed')->count());
    }

    public function test_nothing_ticked_or_junk_ids_changes_nothing(): void
    {
        $this->actingAs($this->member)->get('/leads/bulk-close')->assertRedirect('/leads/list')->assertSessionHas('error');
        $this->actingAs($this->member)->post('/leads/bulk-close', ['reason' => 'other'])->assertRedirect('/leads/list')->assertSessionHas('error');
        $this->actingAs($this->member)->post('/leads/bulk-close', ['reason' => 'other', 'ids' => ['nope', ['x'], 7]])->assertRedirect('/leads/list')->assertSessionHas('error');
        $this->assertSame(0, AuditLog::where('action', 'leads.bulk_closed')->count());
    }

    public function test_a_viewer_cannot_close_and_a_member_only_closes_leads_they_may_see(): void
    {
        $a = $this->lead('Alma');
        $this->close([$a], 'other', $this->viewer)->assertForbidden();
        $this->actingAs($this->viewer)->get('/leads/bulk-close?ids[]='.$a->uuid)->assertForbidden();
        $this->assertNull($a->fresh()->closed_at);

        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();
        $theirs = $this->lead('Theirs', ['owner_id' => $this->owner('Someone Else')->id]);
        $this->close([$theirs], 'other')->assertRedirect()->assertSessionHas('error');
        $this->assertNull($theirs->fresh()->closed_at, 'a lead the member may not open is not touched');
    }

    public function test_the_leads_list_offers_the_button_and_a_closed_lead_can_be_reopened(): void
    {
        $a = $this->lead('Alma');
        $this->actingAs($this->member)->get('/leads/list')->assertOk()->assertSee('Close selected');
        $this->actingAs($this->viewer)->get('/leads/list')->assertOk()->assertDontSee('Close selected');

        $this->close([$a])->assertRedirect();
        $this->actingAs($this->member)->post("/leads/{$a->uuid}/reopen")->assertRedirect();
        $this->assertNull($a->fresh()->closed_at);
    }
}
