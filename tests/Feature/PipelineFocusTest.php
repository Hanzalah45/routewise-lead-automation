<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The new pipeline board shows what the classic deals board shows, to the same people, with the same move action. */
class PipelineFocusTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private $pipeline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
    }

    private function member(Workspace $workspace, string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    private function deal(string $name, ?Owner $owner, int $cents, string $stage = 'Proposal'): Deal
    {
        $company = Company::create(['name' => $name.' Co', 'owner_id' => $owner?->id]);
        $contact = Contact::create(['first_name' => 'Pat', 'last_name' => $name, 'email' => strtolower($name).'@x.example', 'company_id' => $company->id, 'owner_id' => $owner?->id]);

        return Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $this->pipeline->stages->firstWhere('name', $stage)->id, 'name' => $name, 'owner_id' => $owner?->id, 'contact_id' => $contact->id,
            'company_id' => $company->id, 'amount_cents' => $cents, 'amount_status' => 'estimated', 'currency' => 'USD', 'status' => 'open']);
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/deals/board')->assertRedirect('/login');
    }

    public function test_it_shows_every_stage_the_deal_its_value_and_the_open_total(): void
    {
        $this->deal('Anadeal', $this->owner('Ana Agent'), 100000);

        $html = $this->actingAs($this->member($this->workspace))->get('/deals/board')->assertOk()->getContent();

        $this->assertStringContainsString('Anadeal', $html);
        $this->assertStringContainsString('Proposal', $html);
        $this->assertStringContainsString('USD 1,000', $html);
        $this->assertStringContainsString('still open', $html);
        $this->assertStringContainsString('Move to ', $html, 'a deal can be moved from its card');
    }

    public function test_the_owner_filter_narrows_the_board(): void
    {
        $ana = $this->owner('Ana Agent');
        $ben = $this->owner('Ben Agent');
        $this->deal('Anadeal', $ana, 100000);
        $this->deal('Bendeal', $ben, 200000);

        $this->actingAs($this->member($this->workspace))->get('/deals/board?owner='.$ben->id)->assertOk()->assertSee('Bendeal')->assertDontSee('Anadeal');
    }

    public function test_a_member_who_only_sees_their_own_records_does_not_see_other_peoples_deals(): void
    {
        $agent = User::factory()->agent()->create();
        $ownerA = $this->owner('Ana Agent');
        $ownerA->update(['user_id' => $agent->id]);
        $ownerB = $this->owner('Ben Agent');
        $this->deal('Anadeal', $ownerA, 100000);
        $this->deal('Secret Deal Zed', $ownerB, 777000);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();

        $this->actingAs($agent)->get('/deals/board')->assertOk()->assertSee('Anadeal')->assertDontSee('Secret Deal Zed');
    }

    public function test_another_workspace_sees_none_of_it(): void
    {
        $this->deal('Anadeal', $this->owner('Ana Agent'), 100000);
        $other = $this->makeWorkspace('Customer B');

        $this->actingAs($this->member($other))->get('/deals/board')->assertOk()->assertDontSee('Anadeal');
    }
}
