<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Owner;
use App\Models\Tag;
use App\Models\TrashItem;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The workspace tags on contacts, companies and deals (leads are covered in TagsViewsSearchTest). */
class CrmRecordTagsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $manager;
    private Owner $owner;
    private $pipeline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $this->manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
        $this->owner = $this->owner('Mia Manager');
    }

    private function company(): Company
    {
        return Company::create(['name' => 'Brightco', 'domain' => 'brightco.example', 'owner_id' => $this->owner->id]);
    }

    private function contact(): Contact
    {
        return Contact::create(['first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'emma@brightco.example', 'owner_id' => $this->owner->id]);
    }

    private function deal(): Deal
    {
        $stage = $this->pipeline->stages()->orderBy('position')->first();

        return Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $stage->id, 'name' => 'Big deal', 'owner_id' => $this->owner->id,
            'amount_cents' => 250000, 'amount_status' => 'estimated', 'currency' => 'USD', 'status' => 'open']);
    }

    /** @return array<string,array{0:string,1:string}> */
    public static function kinds(): array
    {
        return ['contact' => ['contacts', 'contact'], 'company' => ['companies', 'company'], 'deal' => ['deals', 'deal']];
    }

    private function record(string $kind)
    {
        return $this->$kind();
    }

    #[DataProvider('kinds')]
    public function test_a_tag_is_added_once_whatever_the_case_and_shown_on_the_page(string $base, string $kind): void
    {
        $r = $this->record($kind);
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => '  VIP   customer '])->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'VIP customer'));
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => 'vip CUSTOMER'])->assertSessionHas('status', fn ($m) => str_contains($m, 'already has'));

        $this->assertSame(['VIP customer'], $r->tags()->pluck('name')->all());
        $this->assertSame(1, Tag::count(), 'one tag in the workspace, however it was typed');
        $this->actingAs($this->manager)->get("/{$base}/{$r->uuid}")->assertOk()->assertSee('VIP customer')->assertSee('Remove the tag VIP customer')->assertSee('Add a tag');

        $this->actingAs($this->manager)->delete("/{$base}/{$r->uuid}/tags/".Tag::first()->id)->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, $r->tags()->count());
        $this->actingAs($this->manager)->delete("/{$base}/{$r->uuid}/tags/".Tag::first()->id)->assertRedirect();   // removing twice is harmless
    }

    #[DataProvider('kinds')]
    public function test_bad_names_and_too_many_tags_are_refused(string $base, string $kind): void
    {
        $r = $this->record($kind);
        foreach (['', '   ', str_repeat('a', 31), '<b>x</b>', '-start'] as $bad) {
            $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => $bad])->assertSessionHas('error');
        }
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => ['x']])->assertSessionHas('error');
        for ($i = 1; $i <= Tag::MAX_PER_LEAD; $i++) {
            $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => "T{$i}"])->assertSessionMissing('error');
        }
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => 'One more'])->assertSessionHas('error', fn ($m) => str_contains($m, 'at most'));
        $this->assertSame(Tag::MAX_PER_LEAD, $r->tags()->count());
    }

    public function test_the_same_tag_can_sit_on_a_contact_a_company_and_a_deal_and_settings_counts_them(): void
    {
        foreach (['contacts' => $this->contact(), 'companies' => $this->company(), 'deals' => $this->deal()] as $base => $r) {
            $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => 'VIP'])->assertSessionHas('status');
        }
        $this->assertSame(1, Tag::count());
        $this->actingAs($this->manager)->get('/settings/tags')->assertOk()->assertSee('1 contact')->assertSee('1 company')->assertSee('1 deal');
    }

    public function test_a_viewer_can_read_the_tags_but_not_change_them(): void
    {
        $viewer = User::factory()->viewer()->create();
        $c = $this->contact();
        $c->tags()->attach(Tag::create(['name' => 'VIP', 'slug' => 'vip'])->id);

        $this->actingAs($viewer)->get("/contacts/{$c->uuid}")->assertOk()->assertSee('VIP')->assertDontSee('Add a tag');
        $this->actingAs($viewer)->post("/contacts/{$c->uuid}/tags", ['name' => 'Other'])->assertForbidden();
        $this->actingAs($viewer)->delete("/contacts/{$c->uuid}/tags/".Tag::first()->id)->assertForbidden();
        $this->assertSame(['VIP'], $c->tags()->pluck('name')->all());
    }

    #[DataProvider('kinds')]
    public function test_tags_come_back_when_a_deleted_record_is_restored(string $base, string $kind): void
    {
        $r = $this->record($kind);
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => 'VIP']);
        $this->actingAs($this->manager)->post("/{$base}/{$r->uuid}/tags", ['name' => 'Quote sent']);
        $id = $r->id;

        $this->actingAs($this->manager)->delete("/{$base}/{$r->uuid}")->assertRedirect();
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('taggables')->count(), 'no tag links point at a record that is gone');

        $this->actingAs($this->manager)->post('/trash/'.TrashItem::firstOrFail()->id.'/restore')->assertRedirect();
        $back = $r::findOrFail($id);
        $this->assertEqualsCanonicalizing(['VIP', 'Quote sent'], $back->tags()->pluck('name')->all());
    }

    public function test_the_contacts_and_companies_lists_can_be_filtered_by_tag(): void
    {
        $tagged = $this->contact();
        $other = Contact::create(['first_name' => 'Jack', 'last_name' => 'Other', 'email' => 'jack@other.example', 'owner_id' => $this->owner->id]);
        $co = $this->company();
        Company::create(['name' => 'Plainco', 'domain' => 'plainco.example', 'owner_id' => $this->owner->id]);
        $this->actingAs($this->manager)->post("/contacts/{$tagged->uuid}/tags", ['name' => 'VIP']);
        $this->actingAs($this->manager)->post("/companies/{$co->uuid}/tags", ['name' => 'VIP']);

        $this->actingAs($this->manager)->get('/contacts?tag=vip')->assertOk()->assertSee('Emma Anderson')->assertDontSee('Jack Other');
        $this->actingAs($this->manager)->get('/contacts')->assertSee('Emma Anderson')->assertSee('Jack Other');
        $this->actingAs($this->manager)->get('/companies?tag=VIP')->assertOk()->assertSee('Brightco')->assertDontSee('Plainco');
        $this->actingAs($this->manager)->get('/contacts?tag[]=x')->assertOk();
    }

    public function test_a_tag_deleted_in_settings_is_taken_off_every_record(): void
    {
        $c = $this->contact();
        $this->actingAs($this->manager)->post("/contacts/{$c->uuid}/tags", ['name' => 'VIP']);
        $this->actingAs($this->manager)->delete('/settings/tags/'.Tag::first()->id)->assertRedirect();

        $this->assertSame(0, $c->tags()->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('taggables')->count());
        $this->assertNotNull(Contact::find($c->id), 'the contact stays');
    }
}
