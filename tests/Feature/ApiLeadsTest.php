<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The API's sign-in rules, and leads, follow-ups and meetings through it. */
class ApiLeadsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    }

    private function token(User $user, bool $write = true, $workspace = null): string
    {
        return ApiToken::issue($user, $workspace ?? $this->workspace, 'test', $write)[1];
    }

    private function api(string $method, string $path, array $body = [], ?string $token = null)
    {
        app('auth')->forgetGuards();

        return $this->json($method, '/api/v1/'.$path, $body, ['Authorization' => 'Bearer '.($token ?? $this->token($this->admin))]);
    }

    private function lead(string $first, array $o = []): Lead
    {
        $email = Str::slug($first).'-'.Str::lower(Str::random(4)).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Anderson', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    public function test_without_a_good_token_every_request_is_refused_in_the_one_error_shape(): void
    {
        $this->getJson('/api/v1/leads')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->api('GET', 'leads', token: 'hz_nonsense')->assertStatus(401);

        [$row, $plain] = ApiToken::issue($this->admin, $this->workspace, 'old', true, now()->subDay());
        $this->api('GET', 'leads', token: $plain)->assertStatus(401);
        $row->update(['expires_at' => null, 'revoked_at' => now()]);
        $this->api('GET', 'leads', token: $plain)->assertStatus(401);
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => $plain]);   // only the hash is stored
    }

    public function test_me_says_who_the_token_is(): void
    {
        $this->api('GET', 'me')->assertOk()->assertJsonPath('data.user.role', 'admin')->assertJsonPath('data.workspace.name', 'Test workspace')->assertJsonPath('data.token.can_write', true);
    }

    public function test_writing_needs_a_write_token_a_role_that_may_act_and_a_live_workspace(): void
    {
        $body = ['name' => 'Nia Cole', 'email' => 'nia@cole.example'];
        $this->api('POST', 'leads', $body, $this->token($this->admin, false))->assertStatus(403)->assertJsonPath('error.code', 'token_read_only');
        $viewer = User::factory()->viewer()->create();
        $this->api('POST', 'leads', $body, $this->token($viewer))->assertStatus(403);
        $this->api('GET', 'leads', token: $this->token($viewer))->assertOk();

        $token = $this->token($this->admin);
        $this->workspace->forceFill(['plan' => 'expired'])->save();
        $this->api('POST', 'leads', $body, $token)->assertStatus(402)->assertJsonPath('error.code', 'workspace_read_only');
        $this->workspace->forceFill(['plan' => 'internal', 'status' => 'suspended'])->save();
        $this->api('GET', 'leads', token: $token)->assertStatus(403)->assertJsonPath('error.code', 'workspace_suspended');
        $this->assertSame(0, Lead::count());
    }

    public function test_a_token_loses_access_when_its_person_leaves(): void
    {
        $token = $this->token($this->admin);
        $this->workspace->memberships()->where('user_id', $this->admin->id)->update(['status' => 'revoked']);
        $this->api('GET', 'leads', token: $token)->assertStatus(401);
    }

    public function test_a_lead_can_be_added_listed_and_worked(): void
    {
        $this->owner('Jack Adams', 'GB');
        $made = $this->api('POST', 'leads', $this->goodLead(['country' => 'GB']))->assertCreated()->json('data');
        $this->assertSame('Ellen Fisher', $made['name']);
        $this->assertSame('Jack Adams', $made['owner']['name']);
        $this->assertArrayNotHasKey('raw_payload', $made);

        $this->api('GET', 'leads?q=Ellen&per_page=5')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $made['id']);
        $this->api('POST', "leads/{$made['id']}/notes", ['body' => 'Called twice'])->assertCreated()->assertJsonPath('data.message', 'Called twice');
        $this->api('POST', "leads/{$made['id']}/temperature", ['temperature' => 'hot'])->assertOk()->assertJsonPath('data.temperature', 'hot');
        $this->api('POST', "leads/{$made['id']}/contacted", ['channel' => 'call'])->assertOk()->assertJsonPath('data.first_response_at', fn ($v) => $v !== null);
        $this->api('POST', "leads/{$made['id']}/contacted", ['channel' => 'call'])->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $this->api('POST', "leads/{$made['id']}/close", ['reason' => 'nonsense'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['fields' => ['reason']]]);
        $this->api('POST', "leads/{$made['id']}/close", ['reason' => 'not_interested'])->assertOk()->assertJsonPath('data.closed_reason', 'not_interested');
        $this->api('POST', "leads/{$made['id']}/reopen")->assertOk()->assertJsonPath('data.closed_at', null);
        $this->assertTrue($this->api('GET', "leads/{$made['id']}/events")->assertOk()->json('meta.total') > 3);
    }

    public function test_another_workspaces_lead_does_not_exist_here(): void
    {
        $other = $this->makeWorkspace();
        $theirs = $this->inWorkspace($other, fn () => $this->lead('Theirs'));

        $this->api('GET', "leads/{$theirs->uuid}")->assertStatus(404)->assertJsonPath('error.code', 'not_found');
        $this->api('POST', "leads/{$theirs->uuid}/spam")->assertStatus(404);
        $this->api('GET', 'leads')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_a_member_limited_to_their_own_leads_sees_only_those(): void
    {
        $member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $mine = $this->owner('Mona Member');
        $mine->update(['user_id' => $member->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        $a = $this->lead('Mine', ['owner_id' => $mine->id]);
        $b = $this->lead('NotMine');
        $token = $this->token($member);

        $this->api('GET', 'leads', token: $token)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $a->uuid);
        $this->api('GET', "leads/{$b->uuid}", token: $token)->assertStatus(404);
    }

    public function test_follow_ups_and_meetings(): void
    {
        $lead = $this->lead('Alma');
        $followUp = $this->api('POST', "leads/{$lead->uuid}/follow-ups", ['kind' => 'call', 'due_at' => now()->addDay()->toIso8601String(), 'note' => 'Ring'])->assertCreated()->json('data');
        $this->api('GET', 'follow-ups?status=open')->assertOk()->assertJsonPath('data.0.id', $followUp['id']);
        $this->api('POST', "follow-ups/{$followUp['id']}/complete", ['outcome' => 'Reached'])->assertOk()->assertJsonPath('data.status', 'done');

        $meeting = $this->api('POST', "leads/{$lead->uuid}/meetings", ['title' => 'Demo', 'starts_at' => now()->addDays(2)->toIso8601String(), 'minutes' => 30])->assertCreated()->json('data');
        $this->api('GET', 'meetings')->assertOk()->assertJsonPath('data.0.id', $meeting['id']);
        $this->api('POST', "meetings/{$meeting['id']}/cancel", ['reason' => 'Moved'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    }
}
