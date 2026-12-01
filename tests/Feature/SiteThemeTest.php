<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The public website has a light and a dark theme: a button in the header, the choice applied before the page paints, and a logo for each. */
class SiteThemeTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    public static function pages(): array
    {
        return [['/'], ['/platform'], ['/pricing'], ['/solutions'], ['/integrations'], ['/security'], ['/about'], ['/contact'], ['/resources'], ['/terms']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_every_public_page_carries_the_theme_button_the_early_script_and_both_logos(string $url): void
    {
        $html = $this->get($url)->assertOk()->getContent();

        $this->assertStringContainsString('data-theme-toggle', $html, 'the button in the header');
        $this->assertStringContainsString('aria-label="Switch to the dark theme"', $html);
        $this->assertStringContainsString('<meta name="color-scheme" content="light dark">', $html);
        $this->assertStringContainsString("localStorage.getItem('hz-theme')", $html, 'the saved choice is applied in the head, before the page paints');
        $this->assertMatchesRegularExpression('#<script nonce="[^"]+">try \{ var t = localStorage#', $html, 'the early script carries the page nonce, so the security policy allows it');
        $this->assertStringContainsString('hizflow-logo-clear.svg', $html);
        $this->assertStringContainsString('hizflow-logo-clear-reversed.svg', $html, 'a white logo for the dark theme');
        $this->assertSame(1, substr_count($html, 'class="logo-light"'));
    }

    public function test_the_early_script_only_accepts_the_two_known_choices(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString("t === 'dark' || t === 'light'", $html, 'anything else stored is ignored');
    }

    public function test_the_stylesheet_ships_both_themes(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $css = collect($manifest)->first(fn ($e) => str_ends_with($e['src'] ?? '', 'resources/css/site.scss'))['file'] ?? null;
        $this->assertNotNull($css, 'the website stylesheet is built (run npm run build)');
        $text = (string) file_get_contents(public_path('build/'.$css));

        $this->assertStringContainsString("html[data-theme=dark]", str_replace(['"', "'"], '', $text), 'dark chosen by the visitor');
        $this->assertStringContainsString('prefers-color-scheme:dark', str_replace(' ', '', $text), 'dark by the system setting');
        $this->assertStringContainsString("html:not([data-theme=light])", str_replace(['"', "'"], '', $text), 'a visitor who chose light is never switched');
        $this->assertStringContainsString('.pv-panel', $text, 'the light theme is still there');
    }
}
