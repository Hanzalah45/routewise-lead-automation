<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Company;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Crm\Native\ContactCsv;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** CSV import and export of contacts, pipeline stage settings, and the links from a lead to its CRM records. */
class CrmTransferAndPipelineTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->member = User::factory()->agent()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function csv(string $content, string $name = 'contacts.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function import(string $content)
    {
        return $this->actingAs($this->member)->post('/contacts/import', ['file' => $this->csv($content)]);
    }

    // ------------------------------------------------------------------ lead links

    public function test_a_lead_page_links_to_its_contact_and_deal_in_the_crm(): void
    {
        $this->seedScoring();
        $this->owner('Sam Turner');
        $this->webhook($this->source(), $this->goodLead())->assertCreated();
        $lead = Lead::firstOrFail();

        $page = $this->actingAs($this->member)->get("/leads/{$lead->uuid}")->assertOk();
        $page->assertSee(route('contacts.show', Contact::sole()), false)->assertSee(route('deals.show', Deal::sole()), false)->assertSee('in your CRM');
    }

    // ------------------------------------------------------------------ export

    public function test_export_lists_only_this_workspaces_contacts_and_neutralises_formulas(): void
    {
        Contact::create(['first_name' => '=HYPERLINK("http://evil.example")', 'last_name' => 'Smith', 'email' => 'a@x.example']);
        Contact::create(['first_name' => 'Plain', 'last_name' => 'Person', 'email' => 'p@x.example']);
        $this->inWorkspace($this->makeWorkspace('Other'), fn () => Contact::create(['last_name' => 'Foreign', 'email' => 'f@y.example']));

        $this->actingAs($this->member)->get('/contacts/export')->assertForbidden();   // a member may not take records out
        $response = $this->actingAs($this->admin)->get('/contacts/export')->assertOk();
        $body = $response->streamedContent();

        $this->assertStringContainsString('first_name,last_name,email', $body);
        $this->assertStringContainsString('p@x.example', $body);
        $this->assertStringNotContainsString('f@y.example', $body);
        $this->assertStringContainsString("'=HYPERLINK", $body, 'A leading = is neutralised');
        $this->assertStringNotContainsString(',=HYPERLINK', $body);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }

    public function test_viewers_cannot_import_or_export(): void
    {
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)->get('/contacts/export')->assertForbidden();
        $this->get('/contacts/import')->assertForbidden();
        $this->post('/contacts/import', ['file' => $this->csv("email\na@x.example")])->assertForbidden();
    }

    // ------------------------------------------------------------------ import

    public function test_import_creates_new_contacts_updates_existing_ones_and_keeps_blank_cells(): void
    {
        Contact::create(['first_name' => 'Old', 'last_name' => 'Name', 'email' => 'ana@x.example', 'phone' => '111', 'job_title' => 'Keep me']);

        $this->import("email,first_name,last_name,phone,job_title,company,country\nana@x.example,Ana,Sullivan,,,Sullivan Foods,pt\nBen@Y.example,Ben,Ng,+65 5550 1234,CTO,Ng Labs,sg\n")
            ->assertRedirect(route('contacts.import'))->assertSessionHas('import_result', fn ($r) => $r['created'] === 1 && $r['updated'] === 1 && $r['skipped'] === 0 && $r['fatal'] === null);

        $ana = Contact::where('email', 'ana@x.example')->first();
        $this->assertSame(['Ana', 'Sullivan', '111', 'Keep me', 'PT'], [$ana->first_name, $ana->last_name, $ana->phone, $ana->job_title, $ana->country], 'Blank cells leave existing values alone');
        $this->assertSame('Sullivan Foods', $ana->company->name);
        $ben = Contact::where('email', 'ben@y.example')->first();
        $this->assertSame(['import', 'Ng Labs'], [$ben->source, $ben->company->name]);
        $this->assertSame(2, Company::count());
        $this->assertTrue(\App\Models\AuditLog::where('action', 'crm.contacts_imported')->exists());
    }

    public function test_import_reports_bad_rows_by_line_and_still_saves_the_good_ones(): void
    {
        $this->import("email,last_name,country\ngood@x.example,Good,US\nnot-an-email,Bad,US\n,NoEmail,US\nzz@x.example,Zed,ZZ\nfine@x.example,Fine,DE\n")
            ->assertSessionHas('import_result', function ($r) {
                $lines = array_column($r['errors'], 'line');

                return $r['created'] === 2 && $r['skipped'] === 3 && $lines === [3, 4, 5];
            });

        $this->assertSame(['fine@x.example', 'good@x.example'], Contact::orderBy('email')->pluck('email')->all());
    }

    public function test_import_refuses_files_without_an_email_column_empty_files_and_too_many_rows(): void
    {
        $this->import("name,phone\nAna,1\n")->assertSessionHas('import_result', fn ($r) => str_contains($r['fatal'], '"email" column'));
        $this->import('')->assertSessionHas('import_result', fn ($r) => $r['fatal'] === 'The file is empty.');

        $rows = "email\n".implode("\n", array_map(fn ($i) => "u{$i}@x.example", range(1, ContactCsv::MAX_ROWS + 1)));
        $this->import($rows)->assertSessionHas('import_result', fn ($r) => str_contains($r['fatal'], 'more than '.ContactCsv::MAX_ROWS));
        $this->assertSame(0, Contact::count(), 'A refused file saves nothing');
    }

    public function test_import_accepts_a_byte_order_mark_and_spaced_headers_and_rejects_other_file_types(): void
    {
        $this->import("\xEF\xBB\xBFEmail,First Name,Last Name\nbom@x.example,Bo,Mark\n")->assertSessionHas('import_result', fn ($r) => $r['created'] === 1);
        $this->assertSame('Bo', Contact::where('email', 'bom@x.example')->value('first_name'));

        $this->actingAs($this->member)->post('/contacts/import', ['file' => UploadedFile::fake()->create('contacts.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post('/contacts/import', [])->assertSessionHasErrors('file');
    }

    public function test_an_import_never_touches_another_workspaces_contacts(): void
    {
        $other = $this->makeWorkspace('Other');
        $this->inWorkspace($other, fn () => Contact::create(['last_name' => 'Theirs', 'email' => 'shared@x.example', 'phone' => 'untouched']));

        $this->import("email,phone\nshared@x.example,555 1234\n")->assertSessionHas('import_result', fn ($r) => $r['created'] === 1 && $r['updated'] === 0);

        $this->assertSame('untouched', $this->inWorkspace($other, fn () => Contact::where('email', 'shared@x.example')->value('phone')));
    }

    // ------------------------------------------------------------------ pipeline settings

    private function stage(string $name): PipelineStage
    {
        return app(PipelineProvisioner::class)->ensureDefault()->stages->firstWhere('name', $name);
    }

    public function test_only_admins_can_see_and_change_pipeline_settings(): void
    {
        $this->actingAs($this->member)->get('/pipeline')->assertForbidden();
        $this->put('/pipeline', ['stages' => []])->assertForbidden();
        $this->post('/pipeline/stages', ['name' => 'X', 'probability' => 10])->assertForbidden();

        $this->actingAs($this->admin)->get('/pipeline')->assertOk()->assertSee('Proposal');
    }

    public function test_stages_can_be_renamed_and_open_stages_get_a_new_probability_while_won_and_lost_stay_fixed(): void
    {
        $proposal = $this->stage('Proposal');
        $won = $this->stage('Won');

        $this->actingAs($this->admin)->put('/pipeline', ['stages' => [
            $proposal->id => ['name' => 'Quote sent', 'probability' => 55],
            $won->id => ['name' => 'Closed won', 'probability' => 10],
        ]])->assertSessionHas('status');

        $this->assertSame(['Quote sent', 55], [$proposal->fresh()->name, $proposal->fresh()->probability]);
        $this->assertSame(['Closed won', 100], [$won->fresh()->name, $won->fresh()->probability]);
        $this->put('/pipeline', ['stages' => [$proposal->id => ['name' => '', 'probability' => 5]]])->assertSessionHasErrors('stages.'.$proposal->id.'.name');
        $this->put('/pipeline', ['stages' => [$proposal->id => ['name' => 'Ok', 'probability' => 150]]])->assertSessionHasErrors('stages.'.$proposal->id.'.probability');
    }

    public function test_a_new_stage_is_added_after_the_last_open_stage_and_before_won(): void
    {
        $this->actingAs($this->admin)->post('/pipeline/stages', ['name' => 'Legal review', 'probability' => 60])->assertSessionHas('status');

        $names = app(PipelineProvisioner::class)->ensureDefault()->load('stages')->stages->pluck('name')->all();
        $this->assertSame(['New', 'Qualified', 'Proposal', 'Negotiation', 'Legal review', 'Won', 'Lost'], $names);
    }

    public function test_stages_can_be_reordered_but_open_stages_never_cross_won(): void
    {
        $this->actingAs($this->admin);
        $this->post("/pipeline/stages/{$this->stage('Qualified')->id}/move", ['direction' => 'up']);
        $this->post("/pipeline/stages/{$this->stage('Negotiation')->id}/move", ['direction' => 'down']);   // already last open: stays
        $this->post("/pipeline/stages/{$this->stage('Won')->id}/move", ['direction' => 'up']);             // closed: ignored

        $names = app(PipelineProvisioner::class)->ensureDefault()->load('stages')->stages->pluck('name')->all();
        $this->assertSame(['Qualified', 'New', 'Proposal', 'Negotiation', 'Won', 'Lost'], $names);
    }

    public function test_stage_deletion_rules(): void
    {
        $this->actingAs($this->admin);
        $pipeline = app(PipelineProvisioner::class)->ensureDefault();
        Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $this->stage('Proposal')->id, 'name' => 'Busy', 'status' => 'open']);

        $this->delete("/pipeline/stages/{$this->stage('Proposal')->id}")->assertSessionHas('error');   // has a deal
        $this->delete("/pipeline/stages/{$this->stage('Won')->id}")->assertSessionHas('error');        // closed stage
        $this->delete("/pipeline/stages/{$this->stage('Qualified')->id}")->assertSessionHas('status');

        foreach (['New', 'Negotiation'] as $name) {
            $this->delete("/pipeline/stages/{$this->stage($name)->id}");
        }
        $this->delete("/pipeline/stages/{$this->stage('Proposal')->id}")->assertSessionHas('error');
        $this->assertSame(1, PipelineStage::where('kind', 'open')->count(), 'At least one open stage remains');
    }

    public function test_another_workspaces_stage_cannot_be_changed(): void
    {
        $theirs = $this->inWorkspace($this->makeWorkspace('Other'), fn () => app(PipelineProvisioner::class)->ensureDefault()->stages->first());

        $this->actingAs($this->admin)->delete("/pipeline/stages/{$theirs->id}")->assertNotFound();
        $this->post("/pipeline/stages/{$theirs->id}/move", ['direction' => 'down'])->assertNotFound();
        $this->assertNotNull(PipelineStage::withoutGlobalScope('workspace')->find($theirs->id));
    }
}
