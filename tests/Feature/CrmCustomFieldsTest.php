<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\TrashItem;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The workspace's own fields on contacts and deals, next to leads. */
class CrmCustomFieldsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $manager;
    private User $viewer;
    private Owner $owner;
    private $pipeline;
    private CustomField $service;
    private CustomField $budget;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $this->manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
        $this->viewer = User::factory()->viewer()->create();
        $this->owner = $this->owner('Mia Manager');
        $this->service = CustomField::create(['name' => 'Service needed', 'kind' => 'choice', 'options' => ['Heating', 'Electric'], 'position' => 1]);
        $this->budget = CustomField::create(['name' => 'Budget', 'kind' => 'number', 'position' => 2]);
    }

    private function contact(): Contact
    {
        return Contact::create(['first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'emma@brightco.example', 'owner_id' => $this->owner->id]);
    }

    private function deal(): Deal
    {
        $stage = $this->pipeline->stages()->orderBy('position')->first();

        return Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $stage->id, 'name' => 'Big deal', 'owner_id' => $this->owner->id, 'amount_cents' => 100000, 'currency' => 'USD', 'status' => 'open']);
    }

    public static function kinds(): array
    {
        return ['contact' => ['contacts', 'contact'], 'deal' => ['deals', 'deal']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kinds')]
    public function test_the_fields_show_on_the_page_and_can_be_saved_and_cleared(string $base, string $kind): void
    {
        $r = $this->$kind();
        $this->actingAs($this->manager)->get("/{$base}/{$r->uuid}")->assertOk()->assertSee('Service needed')->assertSee('Budget')->assertSee('Save details');

        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/details", ['custom' => [$this->service->id => 'Heating', $this->budget->id => '1,250.5']])->assertRedirect()->assertSessionHas('status', 'Details saved.');
        $this->assertSame([(string) $this->service->id => 'Heating', (string) $this->budget->id => '1250.5'], $r->fresh()->custom);
        $log = AuditLog::where('action', "crm.{$kind}_details_updated")->firstOrFail();
        $this->assertSame(['Service needed', 'Budget'], $log->meta['fields']);
        $this->assertStringNotContainsString('Heating', json_encode($log->meta), 'the history names the fields, never the values');

        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/details", ['custom' => [$this->service->id => 'Heating', $this->budget->id => '1250.5']])->assertSessionHas('status', 'Nothing changed.');
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/details", ['custom' => [$this->service->id => '', $this->budget->id => '']])->assertSessionHas('status', 'Details saved.');
        $this->assertNull($r->fresh()->custom, 'empty clears every value');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kinds')]
    public function test_a_wrong_value_saves_nothing_at_all(string $base, string $kind): void
    {
        $r = $this->$kind();
        $r->forceFill(['custom' => [(string) $this->service->id => 'Electric']])->save();

        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/details", ['custom' => [$this->service->id => 'Heating', $this->budget->id => 'lots']])->assertSessionHasErrors("custom.{$this->budget->id}");
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/details", ['custom' => [$this->service->id => 'Plumbing']])->assertSessionHasErrors("custom.{$this->service->id}");
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/details", ['custom' => [$this->service->id => ['x']]])->assertSessionHasErrors();
        $this->assertSame([(string) $this->service->id => 'Electric'], $r->fresh()->custom);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kinds')]
    public function test_a_viewer_reads_the_values_but_cannot_change_them(string $base, string $kind): void
    {
        $r = $this->$kind();
        $r->forceFill(['custom' => [(string) $this->service->id => 'Heating']])->save();

        $this->actingAs($this->viewer)->get("/{$base}/{$r->uuid}")->assertOk()->assertSee('Heating')->assertDontSee('Save details');
        $this->actingAs($this->viewer)->post("/{$base}/{$r->uuid}/details", ['custom' => [$this->service->id => 'Electric']])->assertForbidden();
        $this->assertSame('Heating', $r->fresh()->custom[(string) $this->service->id]);
    }

    public function test_a_leads_answers_carry_over_to_its_contact_and_deal_without_overwriting(): void
    {
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $existing = Contact::create(['first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'emma@bright.example', 'owner_id' => $this->owner->id, 'custom' => [(string) $this->service->id => 'Electric']]);

        $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'emma@bright.example', 'email_normalized' => 'emma@bright.example',
            'consent' => true, 'score' => 80, 'tier' => 'hot', 'status' => Lead::STATUS_ROUTED, 'received_at' => now(), 'sla_status' => 'pending', 'owner_id' => $this->owner->id,
            'custom' => [(string) $this->service->id => 'Heating', (string) $this->budget->id => '900']]);
        app(\App\Services\Crm\CrmSyncService::class)->sync($lead);

        $this->assertSame([(string) $this->service->id => 'Electric', (string) $this->budget->id => '900'], $existing->fresh()->custom, 'the contact keeps its own answer and gains the missing one');
        $this->assertSame([(string) $this->service->id => 'Heating', (string) $this->budget->id => '900'], Deal::firstOrFail()->custom, 'a new deal starts from what the lead said');
    }

    public function test_deleting_a_field_clears_it_from_contacts_and_deals_too(): void
    {
        $c = $this->contact();
        $d = $this->deal();
        $c->forceFill(['custom' => [(string) $this->service->id => 'Heating', (string) $this->budget->id => '5']])->save();
        $d->forceFill(['custom' => [(string) $this->service->id => 'Electric']])->save();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete("/settings/fields/{$this->service->id}")->assertRedirect('/settings/fields')->assertSessionHas('status', fn ($m) => str_contains($m, '1 contact and 1 deal'));
        $this->assertSame([(string) $this->budget->id => '5'], $c->fresh()->custom);
        $this->assertNull($d->fresh()->custom);
    }

    public function test_the_values_survive_the_trash_and_a_privacy_erase_removes_them(): void
    {
        $c = $this->contact();
        $c->forceFill(['custom' => [(string) $this->service->id => 'Heating']])->save();
        $id = $c->id;

        $this->actingAs($this->manager)->delete("/contacts/{$c->uuid}")->assertRedirect();
        $this->actingAs($this->manager)->post('/trash/'.TrashItem::firstOrFail()->id.'/restore')->assertRedirect();
        $this->assertSame('Heating', Contact::findOrFail($id)->custom[(string) $this->service->id], 'restored with its fields');

        $d = $this->deal();
        $d->update(['contact_id' => $id]);
        $d->forceFill(['custom' => [(string) $this->service->id => 'Electric']])->save();
        $admin = User::factory()->admin()->create();
        $export = $this->actingAs($admin)->get('/settings/privacy/download?q=emma@brightco.example')->assertOk()->getContent();
        $this->assertStringContainsString('Heating', $export);

        $this->actingAs($admin)->post('/settings/privacy/erase', ['q' => 'emma@brightco.example', 'confirm' => 'ERASE'])->assertRedirect();
        $this->assertNull(Contact::find($id));
        $this->assertNull($d->fresh()->custom, 'the deal that is kept loses its fields');
    }
}
