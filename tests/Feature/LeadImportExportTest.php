<?php

namespace Tests\Feature;

use App\Jobs\ProcessLeadImport;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\LeadSource;
use App\Models\Message;
use App\Models\User;
use App\Services\Leads\Import\LeadImportRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Leads in from a file (upload, map, review, run) and leads out as CSV. */
class LeadImportExportTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->owner('Sam Turner');
    }

    private const HEADER = 'Full Name,Email,Phone,Company,Country,Notes,Temperature,Owner Email';

    private function csv(array $rows, string $header = self::HEADER): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('leads.csv', $header."\n".implode("\n", $rows)."\n");
    }

    private function upload(array $rows, string $header = self::HEADER, ?User $as = null): LeadImport
    {
        $this->actingAs($as ?? $this->member)->post('/leads/import', ['file' => $this->csv($rows, $header)])->assertRedirect();

        return LeadImport::latest('id')->firstOrFail();
    }

    private function map(LeadImport $import, array $options = [], ?User $as = null): \Illuminate\Testing\TestResponse
    {
        $mapping = ['name' => 'Full Name', 'email' => 'Email', 'phone' => 'Phone', 'company' => 'Company', 'country' => 'Country', 'message' => 'Notes', 'temperature' => 'Temperature', 'owner_email' => 'Owner Email'];

        return $this->actingAs($as ?? $this->member)->post("/leads/import/{$import->uuid}/map", $options + ['mapping' => $mapping, 'duplicates' => 'skip']);
    }

    private function runImport(array $rows, array $options = [], ?User $as = null): LeadImport
    {
        $import = $this->upload($rows, self::HEADER, $as);
        $this->map($import, $options, $as)->assertRedirect(route('leads.import.review', $import));
        $this->actingAs($as ?? $this->member)->post("/leads/import/{$import->uuid}/confirm")->assertRedirect();

        return $import->refresh();
    }

    // ------------------------------------------------------------------ step 1 and 2

    public function test_a_name_written_surname_first_is_turned_around_but_company_names_are_not(): void
    {
        $f = [\App\Services\Leads\Import\LeadImportAnalyzer::class, 'firstNameFirst'];

        $this->assertSame('David Collins', $f('Collins, David'));
        $this->assertSame('David Collins', $f('  Collins ,David '));
        $this->assertSame('Acme, Inc.', $f('Acme, Inc.'));
        $this->assertSame('David Collins', $f('David Collins'));
        $this->assertSame('Smith, Jones, Lee', $f('Smith, Jones, Lee'));
        $this->assertSame('', $f(''));
    }

    public function test_the_upload_keeps_the_file_and_guesses_the_columns(): void
    {
        $import = $this->upload(['Emma Anderson,emma@bright.example,+971 4 555 0188,Bright Freight,AE,Wants a demo,hot,']);

        $this->assertSame('uploaded', $import->status);
        $this->assertSame(1, $import->total_rows);
        $this->assertSame(['Full Name', 'Email', 'Phone', 'Company', 'Country', 'Notes', 'Temperature', 'Owner Email'], $import->headers);
        $this->assertSame(['name' => 'Full Name', 'email' => 'Email', 'phone' => 'Phone', 'company' => 'Company', 'country' => 'Country', 'message' => 'Notes', 'temperature' => 'Temperature', 'owner_email' => 'Owner Email'], $import->mapping);
        Storage::disk('local')->assertExists($import->path);
        $this->assertSame(0, Lead::count(), 'nothing becomes a lead at upload');
        $this->actingAs($this->member)->get("/leads/import/{$import->uuid}/map")->assertOk()->assertSee('Emma Anderson')->assertSee('Choose the columns');
    }

    public function test_an_empty_oversized_or_wrong_file_is_refused_and_nothing_is_kept(): void
    {
        $this->actingAs($this->member)->post('/leads/import', ['file' => UploadedFile::fake()->createWithContent('e.csv', '')])->assertSessionHas('error');
        $this->actingAs($this->member)->post('/leads/import', ['file' => UploadedFile::fake()->createWithContent('h.csv', self::HEADER."\n")])->assertSessionHas('error');
        $this->actingAs($this->member)->post('/leads/import', ['file' => UploadedFile::fake()->create('leads.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');

        $many = [];
        for ($i = 0; $i < 5001; $i++) {
            $many[] = "P{$i},p{$i}@x.example,,,,,,";
        }
        $this->actingAs($this->member)->post('/leads/import', ['file' => $this->csv($many)])->assertSessionHas('error');

        $this->assertSame(0, LeadImport::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_mapping_must_name_a_person_and_a_way_to_reach_them_and_use_real_columns(): void
    {
        $import = $this->upload(['Emma,emma@bright.example,,,,,,']);
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/map", ['mapping' => ['email' => 'Email'], 'duplicates' => 'skip'])->assertSessionHasErrors('mapping');
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/map", ['mapping' => ['name' => 'Full Name'], 'duplicates' => 'skip'])->assertSessionHasErrors('mapping');
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/map", ['mapping' => ['name' => 'Nope', 'email' => 'Email'], 'duplicates' => 'skip'])->assertSessionHasErrors('mapping');
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/map", ['mapping' => ['name' => 'Full Name', 'email' => 'Email'], 'duplicates' => 'overwrite'])->assertSessionHasErrors('duplicates');
        $this->assertSame('uploaded', $import->refresh()->status);

        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => $this->owner('Foreign Owner'));
        $this->map($import, ['owner_id' => $foreign->id])->assertSessionHasErrors('owner_id');
        $this->map($import, ['temperature' => 'scorching'])->assertSessionHasErrors('temperature');
    }

    // ------------------------------------------------------------------ step 3: the review saves nothing

    public function test_the_review_counts_ready_invalid_repeated_and_existing_without_saving_anything(): void
    {
        $this->actingAs($this->member)->post('/leads', ['name' => 'Already Here', 'email' => 'already@here.example', 'consent' => '1'])->assertRedirect();
        $before = Lead::count();

        $import = $this->upload([
            'Good One,good@one.example,,Acme,US,,,',
            'Good Two,,+44 7700 900123,,GB,,,',
            'No Contact,,,Acme,US,,,',
            ',nobody@name.example,,,,,,',
            'Bad Email,not-an-email,,,,,,',
            'Same Person,good@one.example,,,,,,',
            'Already Here,already@here.example,,,,,,',
            'Odd Temp,odd@temp.example,,,,,lukewarm,',
            'Ghost Owner,ghost@owner.example,,,,,,nobody@routewise.test',
        ]);
        $this->map($import)->assertRedirect(route('leads.import.review', $import));
        $a = $import->refresh()->analysis;

        $this->assertSame(9, $a['total']);
        $this->assertSame(2, $a['ready']);
        $this->assertSame(1, $a['in_file_duplicates']);
        $this->assertSame(1, $a['existing_duplicates']);
        $this->assertSame(5, $a['invalid']);
        $this->assertSame($before, Lead::count(), 'the review saved nothing');

        $page = $this->actingAs($this->member)->get("/leads/import/{$import->uuid}/review")->assertOk();
        $page->assertSee('Review before importing')->assertSee('The name is missing.')->assertSee('The email address is not valid.')->assertSee('The temperature must be Hot, Warm or Cold.')->assertSee('No active owner has the email');
    }

    // ------------------------------------------------------------------ step 4: the run

    public function test_a_confirmed_import_creates_leads_through_the_normal_pipeline_and_accounts_for_every_row(): void
    {
        $import = $this->runImport([
            'Emma Anderson,emma@bright.example,+971 4 555 0188,Bright Freight,AE,Wants a demo and pricing this week,hot,',
            'Bad Email,nope,,,,,,',
            '=cmd|calc,formula@x.example,,,,,,',
            'Emma Again,emma@bright.example,,,,,,',
        ], ['temperature' => 'cold']);

        $this->assertSame('done', $import->status);
        $this->assertSame([2, 0, 1, 1], [$import->created_count, $import->updated_count, $import->skipped_count, $import->failed_count]);
        $this->assertSame($import->total_rows, $import->created_count + $import->updated_count + $import->skipped_count + $import->failed_count, 'every row is accounted for');

        $emma = Lead::where('email', 'emma@bright.example')->firstOrFail();
        $this->assertTrue($emma->source->kind === 'import' && ! $emma->source->active);
        $this->assertSame($this->member->id, $emma->created_by);
        $this->assertGreaterThan(0, $emma->score);
        $this->assertNotNull($emma->owner_id);
        $this->assertSame('hot', $emma->temperature, 'a temperature in the file wins over the default');
        $this->assertSame('cold', Lead::where('email', 'formula@x.example')->value('temperature'), 'the default applies when the file gives none');
        $this->assertSame(['imported'], array_values(array_intersect(['imported'], $emma->events->pluck('type')->all())));
        $this->assertNotNull($emma->crm_contact_id, 'saved to the CRM like any lead');
        $this->assertSame(0, Message::count(), 'no automatic message goes to an imported lead');
        $this->assertSame(1, AuditLog::where('action', 'leads.imported')->count());
        Storage::disk('local')->assertMissing($import->path);   // the uploaded file holds personal data and is removed once done
    }

    public function test_an_imported_list_starts_no_reply_clock_and_sends_no_alerts_unless_the_person_asks(): void
    {
        $rows = ['Old Customer,old@customer.example,+971 4 555 0111,Old Co,AE,Bought last year,,', 'Another One,another@customer.example,,,,,,'];

        $this->runImport($rows);   // the default: a list of past customers

        $this->assertSame(2, Lead::count());
        foreach (Lead::all() as $lead) {
            $this->assertNotNull($lead->owner_id, 'still scored and given an owner');
            $this->assertNull($lead->first_response_due_at, "{$lead->email}: no reply deadline");
            $this->assertFalse($lead->awaitingFirstResponse(), 'it does not show as waiting or overdue');
        }
        $this->assertSame(0, \App\Models\OutboxMessage::count(), 'nobody is told about 2 old customers');
    }

    public function test_the_person_can_say_the_imported_leads_are_fresh_and_waiting_for_a_reply(): void
    {
        $this->runImport(['Fresh Lead,fresh@lead.example,+971 4 555 0222,Fresh Co,AE,Wants a quote,,'], ['start_clock' => '1']);

        $lead = Lead::where('email', 'fresh@lead.example')->firstOrFail();
        $this->assertNotNull($lead->first_response_due_at);
        $this->assertTrue($lead->awaitingFirstResponse());
        $this->assertGreaterThan(0, \App\Models\OutboxMessage::count(), 'the owner is told, as for any new lead');
    }

    public function test_the_mapping_page_offers_the_choice_in_plain_words(): void
    {
        $import = $this->upload(['Emma Anderson,emma@bright.example,+971 4 555 0188,Bright Freight,AE,Wants a demo,hot,']);

        $this->actingAs($this->member)->get("/leads/import/{$import->uuid}/map")->assertOk()->assertSee('Start the reply timer and tell the owners')->assertSee('past customers');
    }

    public function test_the_problems_file_lists_every_row_that_was_not_created_with_its_reason_and_neutralises_formulas(): void
    {
        $import = $this->runImport([
            'Emma Anderson,emma@bright.example,,,,,,',
            '=HYPERLINK("http://evil"),bad,,,,,,',
            'Emma Again,emma@bright.example,,,,,,',
        ]);

        $this->assertNotNull($import->errors_path);
        $csv = $this->actingAs($this->member)->get("/leads/import/{$import->uuid}/problems")->assertOk()->streamedContent();
        $this->assertStringContainsString('failed', $csv);
        $this->assertStringContainsString('The email address is not valid.', $csv);
        $this->assertStringContainsString('skipped', $csv);
        $this->assertStringContainsString('The same email or phone appears earlier in this file.', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'a cell that would run as a formula is turned back into text');
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_people_who_are_already_leads_follow_the_chosen_policy(): void
    {
        $this->actingAs($this->member)->post('/leads', ['name' => 'Old Lead', 'email' => 'old@lead.example', 'consent' => '1'])->assertRedirect();
        $old = Lead::where('email', 'old@lead.example')->firstOrFail();
        $row = 'Old Lead Renamed,old@lead.example,,Newco,DE,New notes,,';

        $skip = $this->runImport([$row], ['duplicates' => 'skip']);
        $this->assertSame([0, 0, 1], [$skip->created_count, $skip->updated_count, $skip->skipped_count]);
        $this->assertNull($old->refresh()->company);

        $fill = $this->runImport([$row], ['duplicates' => 'fill_blanks']);
        $this->assertSame([0, 1], [$fill->created_count, $fill->updated_count]);
        $old->refresh();
        $this->assertSame(['Newco', 'DE', 'New notes'], [$old->company, $old->country, $old->message]);
        $this->assertSame('Old', $old->first_name, 'a name already there is never overwritten');
        $this->assertContains('import_filled', $old->events->pluck('type')->all());

        $review = $this->runImport([$row], ['duplicates' => 'review']);
        $this->assertSame(1, $review->created_count);
        $this->assertSame(1, Lead::where('duplicate_of_id', $old->id)->count(), 'kept as a linked duplicate to look at');
    }

    public function test_running_an_import_again_does_not_create_anything_twice(): void
    {
        $import = $this->runImport(['Emma Anderson,emma@bright.example,,Bright,AE,Hello,,', 'Leah Park,leah@park.example,,Park,DE,Hello,,']);
        $this->assertSame(2, Lead::count());

        // as if the first run had been interrupted: same import, same file contents, run again
        Storage::disk('local')->put($import->path, self::HEADER."\nEmma Anderson,emma@bright.example,,Bright,AE,Hello,,\nLeah Park,leah@park.example,,Park,DE,Hello,,\n");
        $import->forceFill(['status' => 'mapped'])->save();
        app(LeadImportRunner::class)->run($import);

        $this->assertSame(2, Lead::count());
    }

    public function test_the_monthly_lead_limit_stops_the_import_and_says_so_row_by_row(): void
    {
        $this->workspace->forceFill(['plan' => 'trial'])->save();
        config(['plans.plans.trial.limits.leads_per_month' => 1]);

        $import = $this->runImport(['One,one@x.example,,,,,,', 'Two,two@x.example,,,,,,', 'Three,three@x.example,,,,,,']);

        $this->assertSame([1, 2], [$import->created_count, $import->failed_count]);
        $csv = $this->actingAs($this->member)->get("/leads/import/{$import->uuid}/problems")->streamedContent();
        $this->assertSame(2, substr_count($csv, 'The monthly lead limit of your plan is reached.'));
    }

    public function test_a_chosen_owner_or_an_owner_email_decides_who_gets_the_lead(): void
    {
        $leah = $this->owner('Leah Park');
        $this->runImport(['A One,a@one.example,,,,,,', 'B Two,b@two.example,,,,,,leah.park@routewise.test'], ['owner_id' => $this->owner('Jack Taylor')->id]);

        $this->assertSame('Jack Taylor', Lead::where('email', 'a@one.example')->firstOrFail()->owner->name);
        $this->assertSame($leah->id, Lead::where('email', 'b@two.example')->value('owner_id'), 'the owner email in the file wins over the default');
    }

    public function test_a_large_file_runs_in_the_background_and_is_finished_by_the_job(): void
    {
        Queue::fake();
        $rows = [];
        for ($i = 0; $i < 501; $i++) {
            $rows[] = "Person {$i},person{$i}@bulk.example,,,,,,";
        }
        $import = $this->upload($rows);
        $this->map($import)->assertRedirect();
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/confirm")->assertRedirect();

        $this->assertSame('queued', $import->refresh()->status);
        Queue::assertPushed(ProcessLeadImport::class, fn ($job) => $job->importId === $import->id);
        $this->assertSame(0, Lead::count());

        (new ProcessLeadImport($import->id, $this->workspace->id))->handle(app(LeadImportRunner::class), app(\App\Support\CurrentWorkspace::class));
        $this->assertSame(['done', 501], [$import->refresh()->status, $import->created_count]);
        $this->actingAs($this->member)->get("/leads/import/{$import->uuid}")->assertOk()->assertSee('Import finished');
    }

    // ------------------------------------------------------------------ who may do what

    public function test_a_viewer_cannot_import_and_a_member_sees_only_their_own_imports(): void
    {
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/leads/import')->assertForbidden();
        $this->actingAs($viewer)->post('/leads/import', ['file' => $this->csv(['A,a@b.example,,,,,,'])])->assertForbidden();

        $import = $this->upload(['A,a@b.example,,,,,,']);
        $other = User::factory()->agent()->create();
        $this->actingAs($other)->get("/leads/import/{$import->uuid}")->assertNotFound();
        $this->actingAs($other)->post("/leads/import/{$import->uuid}/confirm")->assertNotFound();
        $this->actingAs($other)->get('/leads/import')->assertOk()->assertDontSee('leads.csv');

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get("/leads/import/{$import->uuid}/map")->assertOk();
        $this->actingAs($this->member)->get('/leads/import')->assertOk()->assertSee('leads.csv');
    }

    public function test_an_import_belongs_to_its_workspace(): void
    {
        $import = $this->upload(['A,a@b.example,,,,,,']);
        $outsider = $this->inWorkspace($this->makeWorkspace('Other customer'), fn () => User::factory()->manager()->create());
        $this->actingAs($outsider)->get("/leads/import/{$import->uuid}")->assertNotFound();
    }

    public function test_the_hidden_import_source_is_not_an_endpoint_and_not_counted_against_the_source_limit(): void
    {
        $this->runImport(['A One,a@one.example,,,,,,']);
        $source = LeadSource::where('kind', 'import')->firstOrFail();

        $this->assertFalse($source->isWebhook());
        $this->webhook($source, $this->goodLead(), [], null, 'any')->assertStatus(403);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/sources')->assertOk()->assertDontSee('import-');
        $this->actingAs($admin)->post("/sources/{$source->id}/rotate")->assertNotFound();
        $this->assertSame(0, app(\App\Services\Billing\Entitlements::class)->usage('sources'));
        $this->assertSame('import', \App\Models\Contact::firstOrFail()->source, 'the CRM shows plain "import", not the random slug');
    }

    // ------------------------------------------------------------------ export

    public function test_export_is_for_managers_admins_and_owners_only(): void
    {
        foreach (['agent', 'viewer'] as $role) {
            $user = User::factory()->{$role}()->create();
            $this->actingAs($user)->get('/leads/export')->assertForbidden();
        }
        $this->actingAs($this->member)->get('/leads/import')->assertOk()->assertSee('Exporting is limited to managers');

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get('/leads/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_export_follows_the_filters_leaves_out_the_message_and_is_audited(): void
    {
        $this->runImport(['Emma Anderson,emma@bright.example,,Bright,AE,Private note about pricing,hot,', 'Leah Park,leah@park.example,,Park,DE,Hello,cold,', '=EVIL(),evil@x.example,,,,,,']);
        $manager = User::factory()->manager()->create();

        $all = $this->actingAs($manager)->get('/leads/export')->streamedContent();
        $this->assertStringContainsString('emma@bright.example', $all);
        $this->assertStringContainsString('leah@park.example', $all);
        $this->assertStringNotContainsString('Private note about pricing', $all, "the customer's message is not exported");
        $this->assertStringContainsString("'=Evil()", $all, 'names are title-cased on intake; the formula prefix is neutralised');
        $this->assertStringStartsWith('lead_id,name,email', $all);

        $hot = $this->actingAs($manager)->get('/leads/export?temperature=hot')->streamedContent();
        $this->assertStringContainsString('emma@bright.example', $hot);
        $this->assertStringNotContainsString('leah@park.example', $hot);

        $future = $this->actingAs($manager)->get('/leads/export?from='.now()->addDay()->toDateString())->streamedContent();
        $this->assertStringNotContainsString('emma@bright.example', $future);

        $entry = AuditLog::where('action', 'leads.exported')->latest('id')->firstOrFail();
        $this->assertSame(['rows' => 0, 'filters' => ['from' => now()->addDay()->toDateString()]], $entry->meta);
    }

    public function test_export_never_crosses_into_another_workspace(): void
    {
        $this->runImport(['Emma Anderson,emma@bright.example,,,,,,']);
        $other = $this->makeWorkspace('Other customer');
        $outsider = $this->inWorkspace($other, fn () => User::factory()->manager()->create());
        $csv = $this->actingAs($outsider)->get('/leads/export')->streamedContent();

        $this->assertStringNotContainsString('emma@bright.example', $csv);
    }
}
