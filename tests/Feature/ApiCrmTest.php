<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Contacts, companies, deals, pipelines and the trash through the API. */
class ApiCrmTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    }

    private function token(User $user, bool $write = true): string
    {
        return ApiToken::issue($user, $this->workspace, 'test', $write)[1];
    }

    private function api(string $method, string $path, array $body = [], ?string $token = null)
    {
        app('auth')->forgetGuards();
        app(RecordVisibility::class)->flush();

        return $this->json($method, '/api/v1/'.$path, $body, ['Authorization' => 'Bearer '.($token ?? $this->token($this->admin))]);
    }

    private function contact(array $body = []): array
    {
        return $this->api('POST', 'contacts', $body + ['first_name' => 'Alma', 'last_name' => 'Reyes', 'email' => 'alma@acme.example', 'company' => 'Acme Ltd'])->assertCreated()->json('data');
    }

    private function deal(array $body = []): array
    {
        return $this->api('POST', 'deals', $body + ['name' => 'Acme rollout', 'amount' => '12,500.50'])->assertCreated()->json('data');
    }

    public function test_contacts_are_added_listed_changed_and_given_notes_and_tasks(): void
    {
        $made = $this->contact(['phone' => '+44 20 7946 0000']);
        $this->assertSame('Acme Ltd', $made['company']['name']);
        $this->assertArrayNotHasKey('workspace_id', $made);
        $this->assertArrayNotHasKey('properties', $made);

        $this->api('GET', 'contacts?q=reyes&per_page=5')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $made['id']);
        $this->api('GET', 'contacts?page=9')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.page', 9)->assertJsonCount(0, 'data');

        // Only what is sent changes: the company, phone and name stay.
        $this->api('PATCH', "contacts/{$made['id']}", ['job_title' => 'Buyer'])->assertOk()->assertJsonPath('data.job_title', 'Buyer')
            ->assertJsonPath('data.company.id', $made['company']['id'])->assertJsonPath('data.phone', '+44 20 7946 0000')->assertJsonPath('data.name', 'Alma Reyes');
        $this->api('POST', 'contacts', ['email' => 'ALMA@acme.example'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['email']]]);

        $this->api('POST', "contacts/{$made['id']}/activities", ['kind' => 'note', 'body' => 'Met at the fair'])->assertCreated();
        $this->workspace->forceFill(['timezone' => 'Asia/Karachi'])->save();
        $task = $this->api('POST', "contacts/{$made['id']}/activities", ['kind' => 'task', 'body' => 'Send quote', 'due_at' => '2030-01-15T10:00:00Z'])->assertCreated()
            ->assertJsonPath('data.due_at', '2030-01-15T10:00:00Z')->json('data');
        $this->api('POST', "contacts/{$made['id']}/activities", ['kind' => 'task', 'body' => 'No date'])->assertStatus(422);
        $this->api('GET', "contacts/{$made['id']}/activities")->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $task['id']);
        $this->api('POST', "activities/{$task['id']}/toggle")->assertOk()->assertJsonPath('data.completed_at', fn ($v) => $v !== null);
    }

    public function test_tags_and_own_fields_follow_the_screens_rules(): void
    {
        $contact = $this->contact();
        $size = CustomField::create(['name' => 'Seats', 'kind' => 'number', 'position' => 1]);
        $note = CustomField::create(['name' => 'Segment', 'kind' => 'text', 'position' => 2]);

        $this->api('POST', "contacts/{$contact['id']}/details", ['custom' => [$size->id => '40', $note->id => 'Mid market']])->assertOk()->assertJsonPath('data.details.0.value', '40');
        $this->api('POST', "contacts/{$contact['id']}/details", ['custom' => [$size->id => '']])->assertOk()->assertJsonPath('data.details.0.value', null)->assertJsonPath('data.details.1.value', 'Mid market');
        $this->api('POST', "contacts/{$contact['id']}/details", ['custom' => [$size->id => 'lots']])->assertStatus(422)->assertJsonPath('error.code', 'refused');

        $this->api('POST', "contacts/{$contact['id']}/tags", ['name' => '<b>'])->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $tag = $this->api('POST', "contacts/{$contact['id']}/tags", ['name' => 'VIP'])->assertOk()->assertJsonPath('data.tags.0.name', 'VIP')->json('data.tags.0.id');
        $this->api('GET', 'contacts?tag=vip')->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('DELETE', "contacts/{$contact['id']}/tags/{$tag}")->assertOk()->assertJsonCount(0, 'data.tags');

        $company = $contact['company']['id'];
        $this->api('POST', "companies/{$company}/tags", ['name' => 'Partner'])->assertOk()->assertJsonPath('data.tags.0.name', 'Partner');
        $deal = $this->deal();
        $id = $this->api('POST', "deals/{$deal['id']}/tags", ['name' => 'Urgent'])->assertOk()->json('data.tags.0.id');
        $this->api('GET', 'deals?tag=urgent')->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('DELETE', "deals/{$deal['id']}/tags/{$id}")->assertOk()->assertJsonCount(0, 'data.tags');
    }

    public function test_companies_are_added_changed_deleted_and_restored(): void
    {
        $made = $this->api('POST', 'companies', ['name' => 'Northbeam', 'domain' => 'https://www.northbeam.example/about', 'notes' => 'Keep'])->assertCreated()->assertJsonPath('data.domain', 'northbeam.example')->json('data');
        $this->contact(['company' => 'Northbeam']);
        $this->api('PATCH', "companies/{$made['id']}", ['industry' => 'Logistics'])->assertOk()->assertJsonPath('data.name', 'Northbeam')->assertJsonPath('data.notes', 'Keep')->assertJsonPath('data.contacts_count', 1);
        $this->api('GET', 'companies?q=north')->assertOk()->assertJsonPath('data.0.id', $made['id']);

        $trash = $this->api('DELETE', "companies/{$made['id']}")->assertOk()->json('data.trash_id');
        $this->api('GET', "companies/{$made['id']}")->assertStatus(404);
        $this->api('GET', 'trash')->assertOk()->assertJsonPath('data.0.title', 'Northbeam')->assertJsonMissingPath('data.0.payload');
        $this->api('POST', "trash/{$trash}/restore")->assertOk();
        $this->api('GET', "companies/{$made['id']}")->assertOk()->assertJsonPath('data.contacts_count', 1);

        $trash = $this->api('DELETE', "companies/{$made['id']}")->json('data.trash_id');
        $this->api('DELETE', "trash/{$trash}")->assertOk();
        $this->api('GET', 'trash')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_deals_are_added_changed_moved_and_shown_on_the_board(): void
    {
        $contact = $this->contact();
        $pipeline = $this->api('GET', 'pipelines')->assertOk()->assertJsonCount(6, 'data.0.stages')->json('data.0');
        $stages = collect($pipeline['stages'])->keyBy('name');

        $deal = $this->deal(['contact_id' => $contact['id'], 'amount_status' => 'confirmed']);
        $this->assertSame(['12500.50', 'confirmed', 'USD', 'New'], [$deal['amount'], $deal['amount_status'], $deal['currency'], $deal['stage']['name']]);
        $this->assertSame($contact['id'], $deal['contact']['id']);
        $this->api('POST', 'deals', ['name' => 'Bad link', 'contact_id' => 'nope'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['contact_id']]]);

        // A change keeps what was not sent; a new amount without a type is an estimate.
        $this->api('PATCH', "deals/{$deal['id']}", ['name' => 'Acme phase 2'])->assertOk()->assertJsonPath('data.amount', '12500.50')->assertJsonPath('data.amount_status', 'confirmed')->assertJsonPath('data.contact.id', $contact['id']);
        $this->api('PATCH', "deals/{$deal['id']}", ['amount' => 900])->assertOk()->assertJsonPath('data.amount', '900.00')->assertJsonPath('data.amount_status', 'estimated')->assertJsonCount(2, 'data.amount_history');

        $this->api('POST', "deals/{$deal['id']}/move", ['stage_id' => $stages['Proposal']['id']])->assertOk()->assertJsonPath('data.stage.name', 'Proposal');
        $this->api('GET', 'deals?status=open&contact='.$contact['id'])->assertOk()->assertJsonPath('meta.total', 1);
        $board = $this->api('GET', "pipelines/{$pipeline['id']}/board")->assertOk()->json('data');
        $this->assertSame('900.00', collect($board)->firstWhere('stage.name', 'Proposal')['totals']['USD']);
        $this->api('POST', "deals/{$deal['id']}/move", ['stage_id' => $stages['Lost']['id'], 'lost_reason' => 'Price'])->assertOk()->assertJsonPath('data.status', 'lost')->assertJsonPath('data.lost_reason', 'Price');

        // A stage of another pipeline is refused and nothing else of the change is saved.
        $other = app(PipelineProvisioner::class)->create('Renewals')->stages->first();
        $this->api('PATCH', "deals/{$deal['id']}", ['name' => 'Half saved', 'stage_id' => $other->id])->assertStatus(422);
        $this->assertSame('Acme phase 2', Deal::first()->name);

        $this->api('POST', "deals/{$deal['id']}/activities", ['kind' => 'call', 'body' => 'Rang them'])->assertCreated();
        $this->api('GET', "deals/{$deal['id']}/activities")->assertOk()->assertJsonPath('data.0.body', 'Rang them');
        $this->api('DELETE', "deals/{$deal['id']}")->assertOk()->assertJsonStructure(['data' => ['trash_id']]);
        $this->assertSame(0, Deal::count());
    }

    public function test_another_workspaces_records_do_not_exist_here(): void
    {
        $other = $this->makeWorkspace();
        [$contact, $company, $deal, $pipeline, $stage, $task, $tag] = $this->inWorkspace($other, function () {
            $pipeline = app(PipelineProvisioner::class)->ensureDefault();
            $company = Company::create(['name' => 'Their Co']);
            $contact = Contact::create(['first_name' => 'Theirs', 'company_id' => $company->id]);
            $stage = $pipeline->stages->first();
            $deal = Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'name' => 'Their deal', 'currency' => 'USD', 'status' => 'open']);
            $task = Activity::create(['contact_id' => $contact->id, 'kind' => 'task', 'body' => 'Theirs', 'due_at' => now()]);

            return [$contact, $company, $deal, $pipeline, $stage, $task, Tag::create(['name' => 'Their tag', 'slug' => 'their tag'])];
        });

        foreach (["contacts/{$contact->uuid}", "companies/{$company->uuid}", "deals/{$deal->uuid}", "contacts/{$contact->uuid}/activities", "pipelines/{$pipeline->id}/board"] as $path) {
            $this->api('GET', $path)->assertStatus(404)->assertJsonPath('error.code', 'not_found');
        }
        $this->api('PATCH', "contacts/{$contact->uuid}", ['first_name' => 'Hacked'])->assertStatus(404);
        $this->api('DELETE', "companies/{$company->uuid}")->assertStatus(404);
        $this->api('POST', "activities/{$task->id}/toggle")->assertStatus(404);
        foreach (['contacts', 'companies', 'deals'] as $list) {
            $this->api('GET', $list)->assertOk()->assertJsonPath('meta.total', 0);
        }

        $mine = $this->deal();
        $this->api('DELETE', "deals/{$mine['id']}/tags/{$tag->id}")->assertStatus(404);
        $this->api('POST', 'deals', ['name' => 'Borrowed', 'stage_id' => $stage->id])->assertStatus(422);
        $this->api('POST', 'deals', ['name' => 'Borrowed', 'contact_id' => $contact->uuid])->assertStatus(422);
        $this->api('POST', "deals/{$mine['id']}/move", ['stage_id' => $stage->id])->assertStatus(422);
    }

    public function test_a_read_only_token_and_a_viewer_cannot_write_and_a_viewer_has_no_trash(): void
    {
        $contact = $this->contact();
        $viewer = User::factory()->viewer()->create();
        foreach ([$this->token($this->admin, false), $this->token($viewer)] as $token) {
            $this->api('POST', 'contacts', ['first_name' => 'No'], $token)->assertStatus(403);
            $this->api('PATCH', "contacts/{$contact['id']}", ['first_name' => 'No'], $token)->assertStatus(403);
            $this->api('DELETE', "contacts/{$contact['id']}", token: $token)->assertStatus(403);
            $this->api('POST', 'deals', ['name' => 'No'], $token)->assertStatus(403);
            $this->api('GET', "contacts/{$contact['id']}", token: $token)->assertOk();
        }
        $this->api('GET', 'trash', token: $this->token($viewer))->assertStatus(403);
        $this->assertSame(1, Contact::count());
    }

    public function test_a_member_deletes_only_their_own_records_and_a_limited_member_sees_only_those(): void
    {
        $member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->owner('Mona Member')->update(['user_id' => $member->id]);
        $theirs = $this->contact();
        $deal = $this->deal(['contact_id' => $theirs['id']]);
        $token = $this->token($member);

        // Reading everything, a member still may not delete what someone else made, nor remove it from the trash.
        $this->api('DELETE', "contacts/{$theirs['id']}", token: $token)->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $trash = $this->api('DELETE', "deals/{$deal['id']}")->json('data.trash_id');
        $this->api('GET', 'trash', token: $token)->assertOk()->assertJsonPath('meta.total', 0);
        $this->api('DELETE', "trash/{$trash}", token: $token)->assertStatus(403);

        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        $this->api('GET', "contacts/{$theirs['id']}", token: $token)->assertStatus(404);
        $this->api('GET', 'contacts', token: $token)->assertOk()->assertJsonPath('meta.total', 0);
        $this->api('POST', 'deals', ['name' => 'Reach', 'contact_id' => $theirs['id']], $token)->assertStatus(422);

        // Their own deal does not name a contact they may not read.
        $own = $this->api('POST', 'deals', ['name' => 'Mine'], $token)->assertCreated()->json('data');
        Deal::where('uuid', $own['id'])->update(['contact_id' => Contact::first()->id]);
        $this->api('GET', "deals/{$own['id']}", token: $token)->assertOk()->assertJsonPath('data.contact', null);
    }
}
