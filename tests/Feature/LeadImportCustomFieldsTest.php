<?php

namespace Tests\Feature;

use App\Models\CustomField;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\User;
use App\Services\Leads\Import\LeadImportAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The workspace's own fields can be filled from columns of an imported file, checked like the same field typed on a lead page. */
class LeadImportCustomFieldsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private CustomField $service;
    private CustomField $postcode;
    private CustomField $budget;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->member = User::factory()->agent()->create();
        $this->owner('Sam Turner');
        $this->service = CustomField::create(['name' => 'Service needed', 'kind' => 'choice', 'options' => ['Heating', 'Electric'], 'position' => 1]);
        $this->postcode = CustomField::create(['name' => 'Postcode', 'kind' => 'text', 'position' => 2]);
        $this->budget = CustomField::create(['name' => 'Budget', 'kind' => 'number', 'position' => 3]);
    }

    private const HEADER = 'Full Name,Email,Service needed,Postcode,Budget';

    private function upload(array $rows): LeadImport
    {
        $file = UploadedFile::fake()->createWithContent('leads.csv', self::HEADER."\n".implode("\n", $rows)."\n");
        $this->actingAs($this->member)->post('/leads/import', ['file' => $file])->assertRedirect();

        return LeadImport::latest('id')->firstOrFail();
    }

    private function mapping(): array
    {
        return ['name' => 'Full Name', 'email' => 'Email', "custom_{$this->service->id}" => 'Service needed', "custom_{$this->postcode->id}" => 'Postcode', "custom_{$this->budget->id}" => 'Budget'];
    }

    private function importRows(array $rows, string $policy = 'skip'): LeadImport
    {
        $import = $this->upload($rows);
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/map", ['mapping' => $this->mapping(), 'duplicates' => $policy])->assertRedirect(route('leads.import.review', $import));
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/confirm")->assertRedirect();

        return $import->refresh();
    }

    public function test_the_mapping_screen_offers_your_fields_and_guesses_columns_named_like_them(): void
    {
        $import = $this->upload(['Emma Anderson,emma@bright.example,Heating,SW1A 1AA,1250']);
        $page = $this->actingAs($this->member)->get("/leads/import/{$import->uuid}/map")->assertOk();
        $page->assertSee('Your field: Service needed')->assertSee('Your field: Postcode')->assertSee('Your field: Budget');
        $guess = app(LeadImportAnalyzer::class)->guessMapping(['Full Name', 'Email', 'Service needed', 'postcode', 'BUDGET']);
        $this->assertSame('Service needed', $guess["custom_{$this->service->id}"]);
        $this->assertSame('postcode', $guess["custom_{$this->postcode->id}"]);
        $this->assertSame('BUDGET', $guess["custom_{$this->budget->id}"]);
    }

    public function test_values_are_saved_on_the_new_lead_and_a_bad_value_fails_only_its_row(): void
    {
        $import = $this->importRows([
            'Emma Anderson,emma@bright.example,Heating,SW1A 1AA,"1,250.5"',
            'Jack Williams,jack@bright.example,Plumbing,M1 4BT,300',          // not one of the choices
            'Sara Lee,sara@bright.example,Electric,E1 6AN,lots',          // not a number
            'Ana Gomez,ana@bright.example,,,',                            // nothing to fill is fine
        ]);

        $this->assertSame([2, 2, 0], [$import->created_count, $import->failed_count, $import->skipped_count]);
        $emma = Lead::where('email_normalized', 'emma@bright.example')->firstOrFail();
        $this->assertSame([(string) $this->service->id => 'Heating', (string) $this->postcode->id => 'SW1A 1AA', (string) $this->budget->id => '1250.5'], $emma->custom);
        $this->assertNull(Lead::where('email_normalized', 'ana@bright.example')->firstOrFail()->custom);
        $this->assertNull(Lead::where('email_normalized', 'jack@bright.example')->first(), 'a bad choice is not saved half-way');

        $problems = Storage::disk('local')->get($import->errors_path);
        $this->assertStringContainsString('Service needed: choose one of the listed options.', $problems);
        $this->assertStringContainsString('Budget: enter a number', $problems);
    }

    public function test_fill_blanks_adds_a_field_only_where_the_existing_lead_has_none(): void
    {
        $existing = Lead::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'emma@bright.example',
            'email_normalized' => 'emma@bright.example', 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending',
            'custom' => [(string) $this->service->id => 'Electric']]);

        $import = $this->importRows(['Emma Anderson,emma@bright.example,Heating,SW1A 1AA,500'], 'fill_blanks');

        $this->assertSame([0, 1], [$import->created_count, $import->updated_count]);
        $this->assertSame([(string) $this->service->id => 'Electric', (string) $this->postcode->id => 'SW1A 1AA', (string) $this->budget->id => '500'], $existing->fresh()->custom, 'the old answer stays, the empty ones are filled');
        $this->assertTrue($existing->events()->where('type', 'import_filled')->where('message', 'like', '%Postcode%')->exists());
    }

    public function test_an_unknown_or_deleted_field_target_is_refused(): void
    {
        $import = $this->upload(['Emma Anderson,emma@bright.example,Heating,SW1A 1AA,1250']);
        $this->actingAs($this->member)->post("/leads/import/{$import->uuid}/map", ['mapping' => ['name' => 'Full Name', 'email' => 'Email', 'custom_9999' => 'Postcode'], 'duplicates' => 'skip'])->assertSessionHasErrors('mapping');
        $this->assertSame(0, Lead::count());
    }
}
