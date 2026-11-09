<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Forms answer odd input with a message, never with a crash: emoji, Arabic, very long text, nulls, arrays, markup. */
class OddInputNeverCrashesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    /** @return array<string, mixed> */
    private function junk(): array
    {
        return [
            'emoji' => '😀🚀 Ünïcödé Zoë',
            'arabic' => 'مرحبا بالعالم',
            'long' => str_repeat('x', 5000),
            'null' => "a\0b",
            'markup' => '<script>alert(1)</script>',
            'array' => ['a' => ['b']],
            'blank' => '   ',
        ];
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, 'admin');
        $user->forceFill(['current_workspace_id' => $this->workspace->id])->save();

        return $user;
    }

    public function test_forms_survive_odd_input(): void
    {
        $this->seedScoring();
        $this->owner('Maya Brooks');
        $this->webhook($this->source(), $this->goodLead())->assertCreated();
        $lead = Lead::firstOrFail();
        $this->actingAs($this->admin());

        $targets = [
            ['/leads', ['name', 'email', 'phone', 'company', 'job_title', 'message', 'country', 'owner_id', 'temperature']],
            ['/contacts', ['first_name', 'last_name', 'email', 'phone', 'job_title', 'company', 'country', 'owner_id']],
            ['/companies', ['name', 'domain', 'industry', 'country', 'owner_id', 'notes']],
            ['/deals', ['name', 'amount', 'currency', 'amount_status', 'expected_close_on', 'stage_id', 'lost_reason']],
            ["/leads/{$lead->uuid}/note", ['body']],
            ["/leads/{$lead->uuid}/follow-ups", ['kind', 'due_at', 'note']],
            ["/leads/{$lead->uuid}/contacted", ['channel', 'note']],
        ];

        foreach ($targets as [$url, $fields]) {
            foreach ($this->junk() as $label => $value) {
                $payload = array_fill_keys($fields, $value);
                $status = $this->post($url, $payload)->getStatusCode();
                $this->assertLessThan(500, $status, "POST {$url} with {$label} answered {$status}");
            }
        }
    }

    public function test_search_and_filters_survive_odd_input(): void
    {
        $this->actingAs($this->admin());

        foreach (['/leads/list', '/contacts', '/companies', '/inbox/conversations', '/calls/recent'] as $url) {
            foreach ($this->junk() as $label => $value) {
                $status = $this->get($url.'?'.http_build_query(['q' => $value, 'owner' => $value, 'tier' => $value, 'page' => $value, 'status' => $value]))->getStatusCode();
                $this->assertLessThan(500, $status, "GET {$url} with {$label} answered {$status}");
            }
        }
    }
}
