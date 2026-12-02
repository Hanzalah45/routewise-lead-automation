<?php

namespace Tests\Feature;

use App\Models\CustomField;
use App\Models\Lead;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Filtering the Leads list by one of the workspace's own fields. */
class LeadFieldFilterTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private CustomField $service;
    private CustomField $postcode;
    private CustomField $budget;
    private CustomField $pets;
    private Lead $heating;
    private Lead $electric;
    private Lead $none;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create();
        $this->service = CustomField::create(['name' => 'Service needed', 'kind' => 'choice', 'options' => ['Heating', 'Electric'], 'position' => 1]);
        $this->postcode = CustomField::create(['name' => 'Postcode', 'kind' => 'text', 'position' => 2]);
        $this->budget = CustomField::create(['name' => 'Budget', 'kind' => 'number', 'position' => 3]);
        $this->pets = CustomField::create(['name' => 'Has pets', 'kind' => 'yes_no', 'position' => 4]);
        $this->heating = $this->lead('Hannah', [$this->service->id => 'Heating', $this->postcode->id => 'SW1A 1AA', $this->budget->id => '1250.5', $this->pets->id => '1']);
        $this->electric = $this->lead('Eli', [$this->service->id => 'Electric', $this->postcode->id => 'M1 4BT', $this->budget->id => '300', $this->pets->id => '0']);
        $this->none = $this->lead('Nora', []);
    }

    private function lead(string $first, array $custom): Lead
    {
        $email = Str::slug($first.'-'.Str::random(4)).'@bright.example';

        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Anderson', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending',
            'custom' => $custom === [] ? null : collect($custom)->mapWithKeys(fn ($v, $k) => [(string) $k => $v])->all()]);
    }

    private function names(string $query): array
    {
        return $this->actingAs($this->member)->get('/leads/list?'.$query)->assertOk()->viewData('leads')->pluck('first_name')->sort()->values()->all();
    }

    public function test_a_choice_field_matches_exactly_and_a_text_field_matches_part_of_the_text(): void
    {
        $this->assertSame(['Hannah'], $this->names("field={$this->service->id}&fv=Heating"));
        $this->assertSame([], $this->names("field={$this->service->id}&fv=Heat"), 'a choice is exact');
        $this->assertSame(['Hannah'], $this->names("field={$this->postcode->id}&fv=sw1a"));
        $this->assertSame(['Eli', 'Hannah'], $this->names("field={$this->postcode->id}&fv=1"), 'part of the text');
        $this->assertSame([], $this->names("field={$this->postcode->id}&fv=".urlencode('%')), 'a % is not a wildcard');
    }

    public function test_number_and_yes_no_fields_match_exactly(): void
    {
        $this->assertSame(['Hannah'], $this->names("field={$this->budget->id}&fv=1250.5"));
        $this->assertSame(['Eli'], $this->names("field={$this->budget->id}&fv=300"));
        $this->assertSame([], $this->names("field={$this->budget->id}&fv=abc"));
        $this->assertSame(['Hannah'], $this->names("field={$this->pets->id}&fv=yes"));
        $this->assertSame(['Eli'], $this->names("field={$this->pets->id}&fv=no"), 'a lead with no answer is not a "no"');
    }

    public function test_a_field_without_a_value_means_any_lead_that_has_one(): void
    {
        $this->assertSame(['Eli', 'Hannah'], $this->names("field={$this->service->id}"));
    }

    public function test_a_missing_or_bad_field_matches_nothing_instead_of_everything(): void
    {
        $this->assertSame([], $this->names('field=99999&fv=x'));
        $this->assertSame([], $this->names('field=abc&fv=x'));
        $this->assertSame(['Eli', 'Hannah', 'Nora'], $this->names(''), 'no filter shows every lead');
        $this->assertLessThan(500, $this->actingAs($this->member)->get('/leads/list?field[]=1&fv[]=x')->status(), 'array input is refused politely, never a server error');
    }

    public function test_the_list_offers_the_field_picker_and_a_view_can_be_saved_with_it(): void
    {
        $this->actingAs($this->member)->get('/leads/list')->assertOk()->assertSee('Your own field')->assertSee('Service needed');
        $this->actingAs($this->member)->get("/leads/list?field={$this->service->id}&fv=Heating")->assertOk()->assertSee('Value of Service needed')->assertSee('Heating');

        $this->actingAs($this->member)->post('/saved-views', ['name' => 'Heating jobs', 'filters' => ['field' => (string) $this->service->id, 'fv' => 'Heating']])->assertRedirect();
        $view = SavedView::firstOrFail();
        $this->assertSame(['field' => (string) $this->service->id, 'fv' => 'Heating'], $view->params);
    }

    public function test_the_export_uses_the_same_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $csv = $this->actingAs($admin)->get("/leads/export?field={$this->service->id}&fv=Heating")->assertOk()->streamedContent();
        $this->assertStringContainsString('Hannah', $csv);
        $this->assertStringNotContainsString('Eli', $csv);
    }
}
