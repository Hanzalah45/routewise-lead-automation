<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\DealBoard;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** HizFlow's own CRM: leads are saved into it, and people can manage contacts, companies, deals and activities. */
class NativeCrmTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->member = User::factory()->agent()->create();
    }

    private function stage(string $name): \App\Models\PipelineStage
    {
        return app(PipelineProvisioner::class)->ensureDefault()->stages->firstWhere('name', $name);
    }

    private function intake(array $override = []): Lead
    {
        $this->owner('Sam Turner');
        $this->webhook($this->source(), $this->goodLead($override))->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    // ------------------------------------------------------------------ intake saves into the native CRM

    public function test_a_lead_is_saved_as_a_contact_a_company_and_a_deal_in_the_first_open_stage(): void
    {
        $lead = $this->intake();

        $this->assertSame('synced', $lead->status);
        $contact = Contact::sole();
        $this->assertSame($contact->uuid, $lead->crm_contact_id);
        $this->assertSame('ellen@northbeam-logistics.example', $contact->email);
        $this->assertSame('Northbeam Logistics', $contact->company->name);
        $this->assertSame('northbeam-logistics.example', $contact->company->domain);
        $this->assertSame($lead->score, $contact->properties['lead_score']);

        $deal = Deal::sole();
        $this->assertSame($deal->uuid, $lead->crm_deal_id);
        $this->assertSame('New', $deal->stage->name);
        $this->assertSame('open', $deal->status);
        $this->assertSame($contact->id, $deal->contact_id);
        $this->assertSame($lead->owner_id, $deal->owner_id);
    }

    public function test_the_same_person_and_company_are_never_created_twice(): void
    {
        $this->intake();
        $this->webhook($this->source(), $this->goodLead(['phone' => '+49 30 5550 7777', 'name' => 'Ellen Fisher-Webster']))->assertCreated();   // same email: a duplicate lead

        $this->webhook($this->source(), $this->goodLead(['email' => 'second@northbeam-logistics.example', 'name' => 'Karl Braun', 'phone' => '+49 30 5550 8888']))->assertCreated();

        $this->assertSame(2, Contact::count(), 'One contact per email address');
        $this->assertSame(1, Company::count(), 'Two people at one company share it');
    }

    public function test_a_free_email_address_does_not_become_the_company_domain(): void
    {
        $this->owner('Sam Turner');
        $this->webhook($this->source(), $this->goodLead(['email' => 'ellen@gmail.com', 'company' => 'Northbeam Logistics']))->assertCreated();

        $this->assertNull(Company::sole()->domain);
    }

    public function test_deal_creation_is_idempotent(): void
    {
        $lead = $this->intake();
        $gateway = app(\App\Services\Crm\NativeCrmGateway::class);

        $again = $gateway->createDeal($lead->refresh(), $lead->crm_contact_id);

        $this->assertSame($lead->crm_deal_id, $again);
        $this->assertSame(1, Deal::count());
    }

    public function test_every_workspace_gets_its_own_default_pipeline(): void
    {
        $mine = app(PipelineProvisioner::class)->ensureDefault();
        $again = app(PipelineProvisioner::class)->ensureDefault();
        $other = $this->inWorkspace($this->makeWorkspace('Other'), fn () => app(PipelineProvisioner::class)->ensureDefault());

        $this->assertSame($mine->id, $again->id);
        $this->assertNotSame($mine->id, $other->id);
        $this->assertSame(['New', 'Qualified', 'Proposal', 'Negotiation', 'Won', 'Lost'], $mine->stages->pluck('name')->all());
        $this->assertSame(1, Pipeline::count());
    }

    // ------------------------------------------------------------------ contacts

    public function test_a_member_can_create_edit_and_delete_a_contact(): void
    {
        $this->actingAs($this->member)->post('/contacts', ['first_name' => 'Ana', 'last_name' => 'Sullivan', 'email' => ' Ana@Sullivan.example ', 'company' => 'Sullivan Foods', 'country' => 'pt'])
            ->assertSessionHasNoErrors();

        $contact = Contact::sole();
        $this->assertSame('ana@sullivan.example', $contact->email);
        $this->assertSame('PT', $contact->country);
        $this->assertSame('Sullivan Foods', $contact->company->name);
        $this->assertSame('manual', $contact->source);

        $this->put("/contacts/{$contact->uuid}", ['first_name' => 'Ana', 'last_name' => 'Sullivan-Costa', 'email' => 'ana@sullivan.example'])->assertRedirect(route('contacts.show', $contact));
        $this->assertSame('Sullivan-Costa', $contact->fresh()->last_name);

        $this->get("/contacts/{$contact->uuid}")->assertOk()->assertSee('Ana Sullivan-Costa');
        $this->delete("/contacts/{$contact->uuid}")->assertRedirect(route('contacts.index'));
        $this->assertSame(0, Contact::count());
        $this->assertSame(1, Company::count(), 'The company is kept');
    }

    public function test_contact_validation(): void
    {
        Contact::create(['email' => 'taken@x.example', 'last_name' => 'Taken']);
        $this->actingAs($this->member);

        $this->post('/contacts', ['email' => 'Taken@x.example', 'last_name' => 'Other'])->assertSessionHasErrors('email');
        $this->post('/contacts', ['job_title' => 'Buyer'])->assertSessionHasErrors('last_name');
        $this->post('/contacts', ['last_name' => 'Ok', 'email' => 'nope'])->assertSessionHasErrors('email');
        $this->post('/contacts', ['last_name' => 'Ok', 'country' => 'ZZ'])->assertSessionHasErrors('country');
        $this->assertSame(1, Contact::count());

        // A phone number alone is enough: many leads only ever message from WhatsApp.
        $this->post('/contacts', ['phone' => '+971 4 555 0188'])->assertSessionHasNoErrors();
        $this->assertSame(2, Contact::count());
    }

    public function test_contacts_can_be_searched_and_the_search_is_literal(): void
    {
        Contact::create(['first_name' => 'Plain', 'last_name' => 'Person', 'email' => 'plain@x.example']);
        Contact::create(['first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => 'maria@lopez.example']);

        $this->actingAs($this->member)->get('/contacts?q=lopez')->assertSee('Maria Lopez')->assertDontSee('Plain Person');
        $this->get('/contacts?q=%25')->assertDontSee('Plain Person')->assertDontSee('Maria Lopez');
    }

    // ------------------------------------------------------------------ companies

    public function test_company_domain_is_cleaned_and_unique(): void
    {
        $this->actingAs($this->member)->post('/companies', ['name' => 'Acme', 'domain' => 'https://www.Acme.example/'])->assertSessionHasNoErrors();
        $this->assertSame('acme.example', Company::sole()->domain);

        $this->post('/companies', ['name' => 'Acme Two', 'domain' => 'acme.example'])->assertSessionHasErrors('domain');
        $this->post('/companies', ['name' => 'Bad', 'domain' => 'not a domain'])->assertSessionHasErrors('domain');
    }

    // ------------------------------------------------------------------ deals

    public function test_a_deal_stores_money_as_cents_and_starts_in_the_first_open_stage(): void
    {
        $contact = Contact::create(['last_name' => 'Buyer', 'email' => 'b@x.example']);

        $this->actingAs($this->member)->post('/deals', ['name' => 'Big order', 'amount' => '12,500.50', 'currency' => 'EUR', 'contact_id' => $contact->id])->assertSessionHasNoErrors();

        $deal = Deal::sole();
        $this->assertSame(1250050, $deal->amount_cents);
        $this->assertSame('EUR', $deal->currency);
        $this->assertSame('New', $deal->stage->name);
        $this->assertSame('EUR 12,500.50', Money::format($deal->amount_cents, $deal->currency));
        $this->post('/deals', ['name' => 'Bad amount', 'amount' => 'twelve', 'currency' => 'USD'])->assertSessionHasErrors('amount');
        $this->post('/deals', ['name' => 'Bad currency', 'currency' => 'XXX'])->assertSessionHasErrors('currency');
    }

    public function test_moving_a_deal_to_won_or_lost_closes_it_and_leaves_a_note_and_reopening_clears_it(): void
    {
        $deal = Deal::create(['pipeline_id' => app(PipelineProvisioner::class)->ensureDefault()->id, 'stage_id' => $this->stage('Proposal')->id, 'name' => 'Deal', 'status' => 'open']);
        $this->actingAs($this->member);

        $this->post("/deals/{$deal->uuid}/move", ['stage_id' => $this->stage('Won')->id])->assertSessionHas('status');
        $deal->refresh();
        $this->assertSame('won', $deal->status);
        $this->assertNotNull($deal->closed_at);
        $this->assertSame('Moved from Proposal to Won.', Activity::where('deal_id', $deal->id)->latest('id')->value('body'));

        $this->post("/deals/{$deal->uuid}/move", ['stage_id' => $this->stage('Lost')->id, 'lost_reason' => 'Went with a competitor']);
        $this->assertSame(['lost', 'Went with a competitor'], [$deal->refresh()->status, $deal->lost_reason]);

        $this->post("/deals/{$deal->uuid}/move", ['stage_id' => $this->stage('Negotiation')->id]);
        $this->assertSame(['open', null, null], [$deal->refresh()->status, $deal->closed_at, $deal->lost_reason]);
    }

    public function test_the_board_totals_each_currency_separately_and_weights_open_stages(): void
    {
        $pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $make = fn (string $stage, int $cents, string $cur) => Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $this->stage($stage)->id, 'name' => "{$stage} {$cents}", 'amount_cents' => $cents, 'currency' => $cur, 'status' => $this->stage($stage)->kind]);
        $make('Proposal', 100000, 'USD');
        $make('Proposal', 50000, 'USD');
        $make('Proposal', 20000, 'EUR');
        $make('Won', 70000, 'USD');

        $columns = app(DealBoard::class)->columns($pipeline->load('stages'))->keyBy(fn ($c) => $c['stage']->name);

        $this->assertSame(3, $columns['Proposal']['count']);
        $this->assertSame(['USD' => 150000, 'EUR' => 20000], $columns['Proposal']['totals']);
        $this->assertSame(['USD' => 75000, 'EUR' => 10000], $columns['Proposal']['weighted'], 'Proposal is weighted at 50%');
        $this->assertSame([], $columns['Won']['weighted'], 'Closed stages are not weighted');

        $this->actingAs($this->member)->get('/deals/board')->assertOk()->assertSee('Proposal')->assertSee('USD 1,500');
    }

    // ------------------------------------------------------------------ activities

    public function test_notes_and_tasks_can_be_added_and_tasks_completed(): void
    {
        $contact = Contact::create(['last_name' => 'Buyer', 'email' => 'b@x.example']);
        $this->actingAs($this->member);

        $this->post("/contacts/{$contact->uuid}/activities", ['kind' => 'note', 'body' => 'Spoke on the phone.'])->assertSessionHasNoErrors();
        $this->post("/contacts/{$contact->uuid}/activities", ['kind' => 'task', 'body' => 'Send the quote.'])->assertSessionHasErrors('due_at');
        $this->post("/contacts/{$contact->uuid}/activities", ['kind' => 'task', 'body' => 'Send the quote.', 'due_at' => now()->subDay()->format('Y-m-d H:i')])->assertSessionHasNoErrors();

        $task = Activity::where('kind', 'task')->sole();
        $this->assertTrue($task->isOverdue());
        $this->get("/contacts/{$contact->uuid}")->assertSee('overdue');

        $this->post("/activities/{$task->id}/toggle");
        $this->assertNotNull($task->fresh()->completed_at);
        $this->assertFalse($task->fresh()->isOverdue());

        $note = Activity::where('kind', 'note')->sole();
        $this->post("/activities/{$note->id}/toggle")->assertNotFound();
    }

    // ------------------------------------------------------------------ roles and isolation

    public function test_a_viewer_can_read_the_crm_but_not_change_it(): void
    {
        $viewer = User::factory()->viewer()->create();
        $contact = Contact::create(['last_name' => 'Buyer', 'email' => 'b@x.example']);

        $this->actingAs($viewer);
        foreach (['/contacts', '/companies', '/deals/board', "/contacts/{$contact->uuid}"] as $path) {
            $this->get($path)->assertOk();
        }
        $this->get('/contacts/new')->assertForbidden();
        $this->post('/contacts', ['last_name' => 'X'])->assertForbidden();
        $this->put("/contacts/{$contact->uuid}", ['last_name' => 'Y'])->assertForbidden();
        $this->delete("/contacts/{$contact->uuid}")->assertForbidden();
        $this->post('/deals', ['name' => 'D', 'currency' => 'USD'])->assertForbidden();
        $this->get("/contacts/{$contact->uuid}")->assertDontSee('Add contact')->assertDontSee('>Delete<', false);
    }

    public function test_another_workspaces_crm_records_are_invisible_and_unreachable(): void
    {
        $contact = Contact::create(['last_name' => 'Mine', 'email' => 'mine@x.example']);
        $company = Company::create(['name' => 'Mine Co']);
        $deal = Deal::create(['pipeline_id' => app(PipelineProvisioner::class)->ensureDefault()->id, 'stage_id' => $this->stage('New')->id, 'name' => 'Mine deal', 'status' => 'open']);

        $other = $this->makeWorkspace('Customer B');
        $b = User::factory()->create();
        $other->addMember($b, 'admin');
        $b->forceFill(['current_workspace_id' => $other->id])->save();

        $this->actingAs($b);
        $this->get('/contacts')->assertDontSee('Mine');
        $this->get("/contacts/{$contact->uuid}")->assertNotFound();
        $this->get("/companies/{$company->uuid}")->assertNotFound();
        $this->get("/deals/{$deal->uuid}")->assertNotFound();
        $this->put("/contacts/{$contact->uuid}", ['last_name' => 'Hacked'])->assertNotFound();
        $this->delete("/deals/{$deal->uuid}")->assertNotFound();
        $this->post("/deals/{$deal->uuid}/move", ['stage_id' => $this->stage('Won')->id])->assertNotFound();
        $this->post("/contacts/{$contact->uuid}/activities", ['kind' => 'note', 'body' => 'planted note'])->assertNotFound();

        $this->assertSame('Mine', $this->inWorkspace($this->workspace, fn () => $contact->fresh()->last_name));
        $this->assertSame(0, Activity::count());
    }

    public function test_forged_ids_from_another_workspace_fail_validation(): void
    {
        $other = $this->makeWorkspace('Customer B');
        $foreign = $this->inWorkspace($other, fn () => [
            'owner' => Owner::create(['name' => 'B Owner', 'email' => 'b@b.example', 'capacity_per_day' => 5, 'active' => true]),
            'contact' => Contact::create(['last_name' => 'B', 'email' => 'bb@b.example']),
            'company' => Company::create(['name' => 'B Co']),
            'stage' => app(PipelineProvisioner::class)->ensureDefault()->stages->first(),
        ]);
        $this->actingAs($this->member);

        $this->post('/deals', ['name' => 'D', 'currency' => 'USD', 'contact_id' => $foreign['contact']->id])->assertSessionHasErrors('contact_id');
        $this->post('/deals', ['name' => 'D', 'currency' => 'USD', 'company_id' => $foreign['company']->id])->assertSessionHasErrors('company_id');
        $this->post('/deals', ['name' => 'D', 'currency' => 'USD', 'owner_id' => $foreign['owner']->id])->assertSessionHasErrors('owner_id');
        $this->post('/deals', ['name' => 'D', 'currency' => 'USD', 'stage_id' => $foreign['stage']->id])->assertSessionHasErrors('stage_id');
        $this->post('/contacts', ['last_name' => 'X', 'owner_id' => $foreign['owner']->id])->assertSessionHasErrors('owner_id');
        $this->assertSame(0, Deal::count());
    }

    public function test_deleting_a_contact_keeps_their_deals(): void
    {
        $contact = Contact::create(['last_name' => 'Buyer', 'email' => 'b@x.example', 'created_by' => $this->member->id]);
        $deal = Deal::create(['pipeline_id' => app(PipelineProvisioner::class)->ensureDefault()->id, 'stage_id' => $this->stage('New')->id, 'contact_id' => $contact->id, 'name' => 'Keep me', 'status' => 'open']);
        $note = \App\Models\Activity::create(['deal_id' => $deal->id, 'contact_id' => $contact->id, 'kind' => 'note', 'body' => 'Spoke to the buyer']);

        // A member can delete what they created; a record someone else made is for a manager.
        $other = Contact::create(['last_name' => 'Not mine', 'email' => 'n@x.example']);
        $this->actingAs($this->member)->delete("/contacts/{$other->uuid}")->assertSessionHas('error');
        $this->assertNotNull($other->fresh());

        $this->actingAs($this->member)->delete("/contacts/{$contact->uuid}");

        $this->assertNull($deal->fresh()->contact_id);
        $this->assertSame(1, Deal::count());
        $this->assertNotNull($note->fresh(), 'the deal keeps its notes when the contact goes');
    }

    public function test_the_sidebar_links_to_the_crm_and_says_the_crm_is_inside_routewise(): void
    {
        // The six-place menu has Pipeline; contacts and companies are one click away on Settings, and the old Deals address still works.
        $this->actingAs($this->member)->get('/settings')->assertOk()
            ->assertSee(route('contacts.index'), false)->assertSee(route('companies.index'), false)->assertSee(route('deals.focus'), false);
        $this->get('/deals')->assertRedirect(route('deals.focus'));
    }

    public function test_money_helper(): void
    {
        $this->assertSame(1250050, Money::toCents('12,500.50'));
        $this->assertNull(Money::toCents(''));
        $this->assertSame('USD 500', Money::format(50000));
        $this->assertSame('Not set', Money::format(null));
    }
}
