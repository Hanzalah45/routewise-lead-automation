<?php

namespace Tests\Feature;

use App\Models\CustomRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Keyboard use and right-to-left layout of the signed-in app. */
class KeyboardAndRtlTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    public function test_every_signed_in_page_starts_with_a_skip_link_that_lands_on_the_main_area(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['/today', '/leads/list', '/alerts', '/team', '/settings/roles', '/billing'] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('href="#main"', $html, "{$url} has no skip link");
            $this->assertStringContainsString('Skip to the main content', $html);
            $this->assertMatchesRegularExpression('/<main id="main" tabindex="-1"/', $html, "{$url}: the skip link has nowhere to land");
            $this->assertLessThan(strpos($html, '<nav'), strpos($html, 'href="#main"'), "{$url}: the skip link must come before the menu");
        }
    }

    public function test_calls_is_in_the_menu_only_when_a_phone_system_is_connected_or_calls_exist(): void
    {
        $admin = User::factory()->admin()->create();
        $menu = fn () => $this->actingAs($admin)->get('/today')->assertOk()->getContent();
        $callsLink = 'href="'.route('calls.focus').'"';

        $html = $menu();
        $this->assertStringNotContainsString($callsLink, $html, 'no phone system and no calls: the menu has no empty Calls place');
        $this->assertStringContainsString('grid-cols-5', $html, 'the phone bar has five places, not a gap');
        $this->actingAs($admin)->get('/settings')->assertOk()->assertSee('Calls from your phone system');
        $this->actingAs($admin)->get('/calls')->assertOk()->assertSee('Calls and call rules')->assertSee('No phone system is connected yet')->assertSee('still opens your own phone')->assertSee($callsLink, false);

        \App\Models\CallRecord::create(['provider' => 'zoom', 'provider_call_id' => 'c1', 'direction' => 'inbound', 'status' => 'ended', 'match_state' => 'none', 'started_at' => now()]);
        $html = $menu();
        $this->assertStringContainsString($callsLink, $html, 'once a call exists, Calls is back');
        $this->assertStringContainsString('grid-cols-6', $html);
    }

    public function test_sign_out_is_written_out_in_the_menu_and_on_the_settings_page(): void
    {
        $user = User::factory()->admin()->create();

        $today = $this->actingAs($user)->get('/today')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<button type="submit"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*Sign out\s*<\/button>/s', $today, 'the wide menu says "Sign out" in words, not only with an icon');
        $this->actingAs($user)->get('/settings')->assertOk()->assertSee('Sign out');   // where a phone, which has no side menu, finds it
    }

    public function test_the_delete_question_closes_with_escape(): void
    {
        $admin = User::factory()->admin()->create();
        CustomRole::create(['name' => 'Sales rep', 'base_role' => 'member', 'scope' => 'own']);

        $html = $this->actingAs($admin)->get('/settings/roles')->assertOk()->getContent();

        $this->assertStringContainsString('x-data="closer" @keydown.escape="close"', $html);
    }

    public function test_the_app_uses_logical_left_and_right_so_right_to_left_mirrors_by_itself(): void
    {
        // ms-/me-/ps-/pe-/start-/end-/text-start/text-end mirror in right-to-left; ml-/mr-/pl-/pr-/left-/right-/text-left/text-right do not.
        $physical = '/(?<![\w-])(?:ml|mr|pl|pr|left|right|border-l|border-r|rounded-l|rounded-r|rounded-tl|rounded-tr|rounded-bl|rounded-br)-(?:\d|\[|px\b|auto\b|full\b)|(?<![\w-])(?:text-left|text-right|float-left|float-right)(?![\w-])|(?<![\w-])(?:space-x|divide-x)-/';
        $bad = [];

        $files = (new Finder())->files()->in(resource_path('views'))->name('*.blade.php')
            ->notPath('site')->notPath('layouts/site.blade.php')->notPath('components/site');
        foreach ($files as $file) {
            foreach (preg_split('/\R/', $file->getContents()) as $n => $line) {
                if (preg_match('/class="[^"]*"/', $line, $m) && preg_match($physical, $m[0])) {
                    $bad[] = $file->getRelativePathname().':'.($n + 1);
                }
            }
        }

        $this->assertSame([], $bad, 'These views use a fixed left/right class that does not flip in right-to-left: '.implode(', ', $bad));
    }

    public function test_the_floating_dialer_sits_at_the_end_of_the_line_not_the_right_edge(): void
    {
        $css = file_get_contents(resource_path('views/partials/zoom-dialer.blade.php'));

        $this->assertStringContainsString('inset-inline-end: 16px', $css);
        $this->assertStringNotContainsString('position: fixed; right:', $css);
    }
}
