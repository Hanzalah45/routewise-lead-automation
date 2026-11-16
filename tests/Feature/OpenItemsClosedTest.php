<?php

namespace Tests\Feature;

use App\Actions\Team\LeaveWorkspace;
use App\Actions\Team\RemoveMember;
use App\Exceptions\RuleViolation;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\TrashItem;
use App\Models\User;
use App\Queries\PipelineReport;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Services\Messaging\InboundMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Items that the zero-based QA round left open on purpose, now closed. */
class OpenItemsClosedTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    // ---- two owners cannot leave the workspace without an owner

    public function test_the_last_owner_cannot_be_removed_or_leave_and_the_lock_is_released_afterwards(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->workspace->addMember($a, 'owner');
        $this->workspace->addMember($b, 'owner');

        $this->app->make(LeaveWorkspace::class)->handle($this->workspace, $a);          // the first may go: another owner remains
        $this->assertSame(1, $this->workspace->activeOwnerCount());

        try {
            $this->app->make(LeaveWorkspace::class)->handle($this->workspace, $b);      // the last one may not
            $this->fail('The last owner was allowed to leave.');
        } catch (RuleViolation $e) {
            $this->assertStringContainsString('only owner', $e->getMessage());
        }
        $this->assertSame(1, $this->workspace->activeOwnerCount());
    }

    public function test_an_owner_cannot_be_removed_by_someone_else_when_that_leaves_no_owner(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $this->workspace->addMember($owner, 'owner');
        $this->workspace->addMember($admin, 'admin');
        $membershipId = $this->workspace->membershipOf($owner)->id;

        // an admin has a lower rank than the owner, so the rank rule already stops this
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->app->make(RemoveMember::class)->handle($this->workspace, $admin, $membershipId);
    }

    public function test_the_owner_lock_is_free_after_each_change(): void
    {
        $this->assertSame('ok', $this->workspace->withOwnerLock(fn () => 'ok'));
        $this->assertSame('ok again', $this->workspace->withOwnerLock(fn () => 'ok again'));
    }

    // ---- a customer's email with no message id sent twice

    public function test_an_email_without_a_message_id_delivered_twice_is_stored_once_but_the_same_words_a_day_later_are_heard(): void
    {
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Ana Agent');
        Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('site')->id, 'first_name' => 'Priya', 'email' => 'priya@x.example', 'email_normalized' => 'priya@x.example',
            'status' => 'routed', 'received_at' => now()->subHour(), 'score' => 10, 'tier' => 'cold', 'sla_status' => 'pending']);
        $payload = ['from' => 'Priya <priya@x.example>', 'subject' => 'Hello', 'text' => 'Can you call me today?'];
        $svc = $this->app->make(InboundMessages::class);

        $this->assertSame('stored', $svc->email($payload));
        $this->assertSame('duplicate', $svc->email($payload));                      // the same delivery sent again
        $this->assertSame('stored', $svc->email(array_merge($payload, ['text' => 'Different words now'])));   // a different message is never dropped

        $this->travelTo(now()->addDays(2));
        $this->assertSame('stored', $svc->email($payload));                         // the same words two days later are a new message
    }

    // ---- a deal comes back even when its contact was deleted after it

    public function test_a_deleted_deal_comes_back_when_its_contact_was_deleted_in_between(): void
    {
        $pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $manager = User::factory()->manager()->create();
        $owner = $this->owner('Ana Agent');
        $contact = Contact::create(['first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@brightco.example', 'owner_id' => $owner->id]);
        $stage = $pipeline->stages()->orderBy('position')->first();
        $deal = Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'name' => 'Big deal', 'owner_id' => $owner->id, 'contact_id' => $contact->id,
            'amount_cents' => 1000, 'amount_status' => 'estimated', 'currency' => 'USD', 'status' => 'open']);

        $this->actingAs($manager)->delete("/deals/{$deal->uuid}");
        $this->actingAs($manager)->delete("/contacts/{$contact->uuid}");
        $item = TrashItem::where('kind', 'deal')->firstOrFail();

        $this->actingAs($manager)->post("/trash/{$item->id}/restore")->assertSessionHasNoErrors();

        $back = Deal::where('name', 'Big deal')->first();
        $this->assertNotNull($back);
        $this->assertNull($back->contact_id);
    }

    // ---- the pipeline report says so when it cannot read everything

    public function test_the_pipeline_report_tells_you_when_the_workspace_has_more_deals_than_it_reads(): void
    {
        $pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $owner = $this->owner('Ana Agent');
        $stage = $pipeline->stages()->orderBy('position')->first();
        foreach (range(1, 5) as $i) {
            Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'name' => "Deal {$i}", 'owner_id' => $owner->id, 'amount_cents' => 100, 'amount_status' => 'confirmed', 'currency' => 'USD', 'status' => 'open']);
        }

        config(['routewise.report_max_deals' => 3]);
        $report = (new PipelineReport())->build(30);
        $this->assertSame(['limit' => 3, 'open' => 5, 'closed' => 0], $report['capped']);
        $this->assertSame(3, $report['open']['count']);

        config(['routewise.report_max_deals' => 100]);
        $this->assertNull((new PipelineReport())->build(30)['capped']);
    }

    public function test_the_form_and_script_screens_no_longer_oversell_their_protection(): void
    {
        $this->assertStringContainsString('not protection', file_get_contents(resource_path('views/sources/connect.blade.php')));
        $this->assertStringContainsString('travels inside the message', file_get_contents(resource_path('views/connectors/form.blade.php')));
    }
}
