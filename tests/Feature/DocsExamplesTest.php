<?php

namespace Tests\Feature;

use App\Docs\Guides;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The requests a reader copies from the guides are really accepted. */
class DocsExamplesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    public function test_the_requests_written_in_the_guides_are_accepted(): void
    {
        $this->seedScoring();
        $this->source();
        $admin = User::factory()->admin()->create();
        $token = ApiToken::issue($admin, $this->workspace, 'docs', true)[1];
        $call = function (string $method, string $path, array $body = []) use ($token) {
            app('auth')->forgetGuards();

            return $this->json($method, '/api/v1'.$path, $body, ['Authorization' => 'Bearer '.$token]);
        };

        // The body of one curl example in a guide, by method and path as written there.
        $written = function (string $slug, string $method, string $path): array {
            $text = str_replace(["\r\n", "\\\n"], ["\n", ' '], file_get_contents(resource_path("docs/{$slug}.md")));
            $pattern = '~curl -X '.$method.' "\{\{base\}\}'.preg_quote($path, '~').'"[^\n]*?-d \'(\{.*?\})\'~';
            $this->assertSame(1, preg_match($pattern, $text, $m), "{$slug}.md has no {$method} {$path} example");
            $body = json_decode($m[1], true);
            $this->assertIsArray($body, "{$slug}.md {$method} {$path}: the body is not valid JSON");

            return $body;
        };

        $lead = $call('POST', '/leads', $written('quickstart', 'POST', '/leads'))->assertCreated()->json('data.id');
        $owner = $call('GET', '/owners')->assertOk()->json('data.0.id');
        $call('GET', '/me')->assertOk();
        $call('GET', '/leads?per_page=5')->assertOk()->assertJsonStructure(['data', 'meta' => ['page', 'per_page', 'total', 'last_page']]);
        $call('GET', '/leads?sla=open&tier=hot')->assertOk();
        $call('GET', "/leads/{$lead}/events")->assertOk();
        $call('POST', "/leads/{$lead}/assign", ['owner_id' => $owner] + $written('work-with-leads', 'POST', '/leads/LEAD_ID/assign'))->assertOk();
        $call('POST', "/leads/{$lead}/contacted", $written('work-with-leads', 'POST', '/leads/LEAD_ID/contacted'))->assertOk();
        $this->travelTo('2026-12-02 09:00:00');
        $call('POST', "/leads/{$lead}/follow-ups", $written('work-with-leads', 'POST', '/leads/LEAD_ID/follow-ups'))->assertCreated();
        $call('POST', "/leads/{$lead}/meetings", $written('work-with-leads', 'POST', '/leads/LEAD_ID/meetings'))->assertCreated();
        $call('POST', "/leads/{$lead}/close", $written('work-with-leads', 'POST', '/leads/LEAD_ID/close'))->assertOk();
        $call('POST', "/leads/{$lead}/reopen")->assertOk();

        $contact = $call('POST', '/contacts', $written('crm-records', 'POST', '/contacts'))->assertCreated()->json('data.id');
        $call('PATCH', "/contacts/{$contact}", $written('crm-records', 'PATCH', '/contacts/CONTACT_ID'))->assertOk();
        $deal = $call('POST', '/deals', ['contact_id' => $contact] + $written('crm-records', 'POST', '/deals'))->assertCreated()->json('data.id');
        $stage = $call('GET', '/pipelines')->assertOk()->json('data.0.stages.1.id');
        $call('POST', "/deals/{$deal}/move", ['stage_id' => $stage])->assertOk();
        $trash = $call('DELETE', "/contacts/{$contact}")->assertOk()->json('data.trash_id');
        $call('POST', "/trash/{$trash}/restore")->assertOk();
    }

    public function test_the_signing_example_matches_what_the_webhook_checks(): void
    {
        $this->seedScoring();
        $source = $this->source();
        $body = '{"email":"amelia@example.com","first_name":"Amelia","message":"Please call me","external_id":"web-1001"}';
        $this->assertStringContainsString($body, file_get_contents(resource_path('docs/send-enquiries.md')));
        $t = time();
        $signature = "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", $source->secret());
        $send = fn () => $this->call('POST', "/api/v1/webhooks/{$source->slug}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ROUTEWISE_SIGNATURE' => $signature], $body);

        $send()->assertCreated()->assertJsonStructure(['id', 'status', 'score', 'tier', 'owner']);
        $send()->assertOk()->assertJsonPath('replay', true);
        $this->assertSame(Guides::meta('send-enquiries')['title'], 'Send enquiries in');
    }
}
