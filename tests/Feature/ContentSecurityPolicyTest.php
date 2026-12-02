<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The Content-Security-Policy: strict for scripts, every inline script carries the response's nonce, and nothing executable is left unmarked. */
class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function csp($response): string
    {
        return (string) $response->headers->get('Content-Security-Policy');
    }

    public function test_every_kind_of_response_carries_a_policy_that_forbids_foreign_and_injected_scripts(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['/dashboard', '/leads', '/billing', '/settings/integrations', '/missing-page-xyz'] as $path) {
            $csp = $this->csp($this->get($path));
            $this->assertStringContainsString("default-src 'self'", $csp, $path);
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9_-]{20,}'/", $csp, $path);
            $this->assertStringNotContainsString("'unsafe-eval'", $csp, $path);
            $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp, $path);
            $this->assertStringContainsString("object-src 'none'", $csp);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp);
            $this->assertStringContainsString("base-uri 'self'", $csp);
        }
        $this->assertStringContainsString("default-src 'self'", $this->csp($this->get('/')), 'the public website too');
    }

    public function test_the_nonce_changes_on_every_response_and_matches_the_inline_scripts_in_the_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $a = $this->get('/dashboard');
        $b = $this->get('/dashboard');
        preg_match("/'nonce-([^']+)'/", $this->csp($a), $na);
        preg_match("/'nonce-([^']+)'/", $this->csp($b), $nb);

        $this->assertNotSame($na[1], $nb[1]);
        $this->assertStringContainsString('nonce="'.$na[1].'"', $a->getContent());
        $this->assertStringNotContainsString('nonce="'.$na[1].'"', $b->getContent(), 'the nonce of one response is not in another');
    }

    public function test_no_executable_inline_script_or_inline_handler_is_left_without_a_nonce(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $paths = ['/dashboard', '/leads', '/owners', '/crm/report', '/deals', '/billing', '/settings/integrations', '/inbox', '/meetings', '/calls', '/follow-ups'];
        foreach ($paths as $path) {
            $html = $this->get($path)->getContent();
            preg_match_all('/<script(?![^>]*\bsrc=)(?![^>]*type="application\/ld\+json")([^>]*)>/i', $html, $m);
            foreach ($m[1] as $attrs) {
                $this->assertStringContainsString('nonce="', $attrs, "{$path}: an inline script has no nonce");
            }
            $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit|input|load|error|focus|blur)\s*=/i', $html, "{$path}: an inline event handler would be blocked");
        }
        $login = $this->post('/logout') && true;   // the sign-in page is a guest page with inline scripts too
        $html = $this->get('/login')->getContent();
        preg_match_all('/<script(?![^>]*\bsrc=)(?![^>]*type="application\/ld\+json")([^>]*)>/i', $html, $m);
        foreach ($m[1] as $attrs) {
            $this->assertStringContainsString('nonce="', $attrs, '/login: an inline script has no nonce');
        }
    }

    public function test_a_script_injected_through_stored_text_is_escaped_and_would_not_have_the_nonce_anyway(): void
    {
        $admin = User::factory()->admin()->create();
        $payload = '<script>alert(1)</script>';
        $this->actingAs($admin)->post('/leads', ['name' => $payload.' Anderson', 'email' => 'x@evil.example', 'consent' => '1'])->assertRedirect();
        $page = $this->actingAs($admin)->get('/leads/list')->assertOk();

        $this->assertStringNotContainsString($payload, $page->getContent());
        $this->assertStringNotContainsString('<script>alert', $page->getContent(), 'stored text is escaped or stripped, never output raw');
    }

    public function test_stripe_pages_may_receive_a_form_redirect_only_when_stripe_is_the_provider(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        config(['plans.provider' => 'none']);
        $this->assertStringContainsString("form-action 'self'", $this->csp($this->get('/billing')));
        $this->assertStringNotContainsString('stripe.com', $this->csp($this->get('/billing')));

        config(['plans.provider' => 'stripe']);
        $this->assertStringContainsString('https://checkout.stripe.com https://billing.stripe.com', $this->csp($this->get('/billing')));
    }

    public function test_report_mode_uses_the_report_only_header_and_off_sends_none(): void
    {
        config(['routewise.csp' => 'report']);
        $r = $this->get('/');
        $this->assertNull($r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'self'", (string) $r->headers->get('Content-Security-Policy-Report-Only'));

        config(['routewise.csp' => 'off']);
        $r = $this->get('/');
        $this->assertNull($r->headers->get('Content-Security-Policy'));
        $this->assertNull($r->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_the_other_baseline_headers_are_still_there(): void
    {
        $r = $this->get('/');
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $r->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $r->headers->get('Referrer-Policy'));
    }
}
