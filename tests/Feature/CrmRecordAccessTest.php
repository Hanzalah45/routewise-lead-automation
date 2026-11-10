<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Contacts, companies, deals and the pipeline report follow the same "members see their own" rule as leads. */
class CrmRecordAccessTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $ana;
    private User $ben;
    private Owner $ownerAna;
    private Owner $ownerBen;
    private Company $coAna;
    private Company $coBen;
    private Contact $ctAna;
    private Contact $ctBen;
    private Deal $dealAna;
    private Deal $dealBen;
    private $pipeline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $this->ana = User::factory()->agent()->create(['name' => 'Ana Agent']);
        $this->ben = User::factory()->agent()->create(['name' => 'Ben Agent']);
        $this->ownerAna = $this->owner('Ana Agent');
        $this->ownerBen = $this->owner('Ben Agent');
        $this->ownerAna->update(['user_id' => $this->ana->id]);
        $this->ownerBen->update(['user_id' => $this->ben->id]);

        $this->coAna = Company::create(['name' => 'Anaco Ltd', 'owner_id' => $this->ownerAna->id]);
        $this->coBen = Company::create(['name' => 'Hiddenson Holdings', 'owner_id' => $this->ownerBen->id]);
        $this->ctAna = Contact::create(['first_name' => 'Alma', 'last_name' => 'Anaperson', 'email' => 'alma@anaco.example', 'company_id' => $this->coAna->id, 'owner_id' => $this->ownerAna->id]);
        $this->ctBen = Contact::create(['first_name' => 'Zelda', 'last_name' => 'Hiddenson', 'email' => 'zelda@hiddenson.example', 'company_id' => $this->coBen->id, 'owner_id' => $this->ownerBen->id]);
        $this->dealAna = $this->deal('Anadeal', $this->ownerAna, $this->ctAna, $this->coAna, 100000);
        $this->dealBen = $this->deal('Secret Deal Zed', $this->ownerBen, $this->ctBen, $this->coBen, 777000);

        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();
    }

    private function deal(string $name, Owner $owner, Contact $contact, Company $company, int $cents): Deal
    {
        $stage = $this->pipeline->stages->firstWhere('name', 'Proposal');

        return Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $stage->id, 'name' => $name, 'owner_id' => $owner->id, 'contact_id' => $contact->id,
            'company_id' => $company->id, 'amount_cents' => $cents, 'amount_status' => 'estimated', 'currency' => 'USD', 'status' => 'open']);
    }

    public function test_a_member_sees_only_their_own_contacts_companies_and_deals(): void
    {
        $this->actingAs($this->ana)->get('/contacts')->assertOk()->assertSee('Anaperson')->assertDontSee('Hiddenson');
        $this->actingAs($this->ana)->get('/companies')->assertOk()->assertSee('Anaco Ltd')->assertDontSee('Hiddenson Holdings');
        $this->actingAs($this->ana)->get('/deals/board')->assertOk()->assertSee('Anadeal')->assertDontSee('Secret Deal Zed');
        $this->actingAs($this->ana)->get('/contacts?q=zelda')->assertOk()->assertDontSee('Hiddenson');
        $this->actingAs($this->ana)->get('/deals/board?owner='.$this->ownerBen->id)->assertOk()->assertDontSee('Secret Deal Zed');
    }

    public function test_someone_elses_record_cannot_be_reached_or_changed_by_changing_the_url(): void
    {
        foreach (["/contacts/{$this->ctBen->uuid}", "/contacts/{$this->ctBen->uuid}/edit", "/companies/{$this->coBen->uuid}", "/companies/{$this->coBen->uuid}/edit", "/deals/{$this->dealBen->uuid}", "/deals/{$this->dealBen->uuid}/edit"] as $url) {
            $this->actingAs($this->ana)->get($url)->assertNotFound();
        }
        $this->actingAs($this->ana)->put("/contacts/{$this->ctBen->uuid}", ['first_name' => 'Hacked', 'email' => 'zelda@hiddenson.example'])->assertNotFound();
        $this->actingAs($this->ana)->put("/deals/{$this->dealBen->uuid}", ['name' => 'Hacked', 'currency' => 'USD', 'amount' => '1'])->assertNotFound();
        $this->actingAs($this->ana)->post("/deals/{$this->dealBen->uuid}/move", ['stage_id' => $this->pipeline->stages->firstWhere('name', 'Won')->id])->assertNotFound();
        $this->actingAs($this->ana)->post("/deals/{$this->dealBen->uuid}/activities", ['kind' => 'note', 'body' => 'x'])->assertNotFound();
        $this->actingAs($this->ana)->post("/contacts/{$this->ctBen->uuid}/activities", ['kind' => 'note', 'body' => 'x'])->assertNotFound();
        $this->actingAs($this->ana)->delete("/deals/{$this->dealBen->uuid}")->assertNotFound();
        $this->actingAs($this->ana)->delete("/contacts/{$this->ctBen->uuid}")->assertNotFound();
        $this->actingAs($this->ana)->delete("/companies/{$this->coBen->uuid}")->assertNotFound();

        $this->assertSame('Secret Deal Zed', $this->dealBen->refresh()->name);
        $this->assertSame('Zelda', $this->ctBen->refresh()->first_name);
        $this->assertSame('open', $this->dealBen->status);
    }

    public function test_a_task_on_someone_elses_record_cannot_be_completed(): void
    {
        $task = \App\Models\Activity::create(['deal_id' => $this->dealBen->id, 'contact_id' => $this->ctBen->id, 'user_id' => $this->ben->id, 'kind' => 'task', 'body' => 'Call Zelda', 'due_at' => now()->addDay()]);
        $this->actingAs($this->ana)->post("/activities/{$task->id}/toggle")->assertNotFound();
        $this->assertNull($task->refresh()->completed_at);
        $this->actingAs($this->ben)->post("/activities/{$task->id}/toggle")->assertRedirect();
        $this->assertNotNull($task->refresh()->completed_at);
    }

    public function test_records_linked_to_a_visible_one_do_not_leak_through_the_relation(): void
    {
        // Ana's company also holds one of Ben's contacts and deals
        $ben = Contact::create(['first_name' => 'Quill', 'last_name' => 'Leaky', 'email' => 'quill@leak.example', 'company_id' => $this->coAna->id, 'owner_id' => $this->ownerBen->id]);
        $leak = $this->deal('Leaky Deal', $this->ownerBen, $ben, $this->coAna, 555000);

        $page = $this->actingAs($this->ana)->get("/companies/{$this->coAna->uuid}")->assertOk();
        $page->assertSee('Anaperson')->assertSee('Anadeal')->assertDontSee('Leaky')->assertDontSee('Quill');
        $this->actingAs($this->ana)->get('/companies')->assertOk()->assertSee('Anaco Ltd');

        // a visible deal that points at a contact and company the member cannot read does not name them
        $this->dealAna->update(['contact_id' => $this->ctBen->id, 'company_id' => $this->coBen->id]);
        $this->actingAs($this->ana)->get("/deals/{$this->dealAna->uuid}")->assertOk()->assertDontSee('Hiddenson')->assertDontSee('Zelda');

        // a visible contact's page lists only the deals the member may read
        $this->dealBen->update(['contact_id' => $this->ctAna->id]);
        $this->actingAs($this->ana)->get("/contacts/{$this->ctAna->uuid}")->assertOk()->assertDontSee('Secret Deal Zed');
    }

    public function test_the_pipeline_report_and_board_count_only_the_members_own_deals(): void
    {
        $report = $this->actingAs($this->ana)->get('/reports/pipeline')->assertOk();
        $report->assertSee('USD 1,000')->assertDontSee('7,770')->assertDontSee('Secret Deal Zed');
        $this->actingAs($this->ana)->get('/deals/board')->assertDontSee('USD 7,770');

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get('/reports/pipeline')->assertOk()->assertSee('USD 8,770');
        $this->actingAs($manager)->get('/deals/board')->assertSee('Secret Deal Zed');
    }

    public function test_the_contact_export_contains_only_readable_contacts(): void
    {
        // Taking records out follows the same "Export records" rule as leads: a member is refused, a manager gets everything they may read.
        $this->actingAs($this->ana)->get('/contacts/export')->assertForbidden();

        $manager = User::factory()->manager()->create();
        $csv = $this->actingAs($manager)->get('/contacts/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('alma@anaco.example', $csv);
        $this->assertStringContainsString('zelda@hiddenson.example', $csv);
    }

    public function test_an_import_cannot_overwrite_a_contact_the_member_may_not_read_and_new_rows_are_theirs(): void
    {
        $csv = "first_name,last_name,email\nHacked,Name,zelda@hiddenson.example\nNew,Person,new@person.example\n";
        $file = UploadedFile::fake()->createWithContent('contacts.csv', $csv);
        $this->actingAs($this->ana)->post('/contacts/import', ['file' => $file])->assertRedirect();

        $this->assertSame('Zelda', $this->ctBen->refresh()->first_name, "someone else's contact is not overwritten");
        $new = Contact::where('email', 'new@person.example')->firstOrFail();
        $this->assertSame($this->ownerAna->id, $new->owner_id);
        $this->assertSame($this->ana->id, $new->created_by);
        $this->actingAs($this->ana)->get("/contacts/{$new->uuid}")->assertOk();
    }

    public function test_new_records_belong_to_the_member_who_creates_them(): void
    {
        $this->actingAs($this->ana)->post('/contacts', ['first_name' => 'Nina', 'last_name' => 'Newcontact', 'email' => 'nina@new.example'])->assertRedirect();
        $contact = Contact::where('email', 'nina@new.example')->firstOrFail();
        $this->assertSame([$this->ownerAna->id, $this->ana->id], [$contact->owner_id, $contact->created_by]);

        $this->actingAs($this->ana)->post('/companies', ['name' => 'Newco'])->assertRedirect();
        $this->assertSame($this->ownerAna->id, Company::where('name', 'Newco')->value('owner_id'));

        $this->actingAs($this->ana)->post('/deals', ['name' => 'Newdeal', 'currency' => 'USD', 'contact_id' => $contact->id])->assertRedirect();
        $deal = Deal::where('name', 'Newdeal')->firstOrFail();
        $this->assertSame([$this->ownerAna->id, $this->ana->id], [$deal->owner_id, $deal->created_by]);
        $this->actingAs($this->ana)->get("/deals/{$deal->uuid}")->assertOk();
    }

    public function test_a_member_cannot_hand_a_record_to_someone_else_unless_the_workspace_allows_it(): void
    {
        Setting::put(RecordVisibility::REASSIGN_KEY, '0');
        $this->actingAs($this->ana)->post('/contacts', ['first_name' => 'Gift', 'email' => 'gift@new.example', 'owner_id' => $this->ownerBen->id])->assertSessionHasErrors('owner_id');
        $this->assertNull(Contact::where('email', 'gift@new.example')->first());

        Setting::put(RecordVisibility::REASSIGN_KEY, '1');
        $this->actingAs($this->ana)->post('/contacts', ['first_name' => 'Gift', 'email' => 'gift@new.example', 'owner_id' => $this->ownerBen->id])->assertRedirect();
        $this->assertSame($this->ownerBen->id, Contact::where('email', 'gift@new.example')->value('owner_id'));
    }

    public function test_a_deal_cannot_be_linked_to_a_contact_or_company_the_member_may_not_read(): void
    {
        $this->actingAs($this->ana)->post('/deals', ['name' => 'Sneaky', 'currency' => 'USD', 'contact_id' => $this->ctBen->id])->assertSessionHasErrors('contact_id');
        $this->actingAs($this->ana)->post('/deals', ['name' => 'Sneaky', 'currency' => 'USD', 'company_id' => $this->coBen->id])->assertSessionHasErrors('company_id');
        $this->assertNull(Deal::where('name', 'Sneaky')->first());
    }

    public function test_managers_admins_owners_and_viewers_still_read_every_record(): void
    {
        foreach (['manager', 'admin', 'owner', 'viewer'] as $role) {
            $user = User::factory()->{$role}()->create();
            $this->actingAs($user)->get('/contacts')->assertSee('Hiddenson');
            $this->actingAs($user)->get("/deals/{$this->dealBen->uuid}")->assertOk();
            $this->actingAs($user)->get("/companies/{$this->coBen->uuid}")->assertOk();
        }
    }

    public function test_no_crm_page_shows_another_members_records(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $route->gatherMiddleware(), true) || str_contains($route->uri(), '{')) {
                continue;
            }
            $response = $this->actingAs($this->ana)->get('/'.$route->uri());
            if ($response->getStatusCode() === 200) {
                foreach (['Hiddenson', 'Zelda', 'Secret Deal Zed', 'zelda@'] as $secret) {
                    $this->assertStringNotContainsString($secret, $response->streamedContent ?? $response->getContent(), "/{$route->uri()} shows another member's record ({$secret})");
                }
            }
            $checked++;
        }
        $this->assertGreaterThan(10, $checked);
    }

    public function test_the_all_setting_keeps_the_old_shared_behaviour(): void
    {
        Setting::put(RecordVisibility::SCOPE_KEY, 'all');
        app(RecordVisibility::class)->flush();
        $this->actingAs($this->ana)->get('/contacts')->assertSee('Hiddenson');
        $this->actingAs($this->ana)->get("/deals/{$this->dealBen->uuid}")->assertOk();
    }
}
