<?php

namespace Tests\Feature;

use App\Site\LegalFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The legal pages are honest drafts until the owner supplies the facts and marks them final; they use the product name from config and never show an unfilled fact as if it were real. */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    private function fill(array $over = []): void
    {
        config(['site.legal' => $over + ['entity' => 'Corehives Ltd', 'address' => '1 High Street, London', 'email' => 'privacy@example.com', 'hosting' => 'Hetzner', 'hosting_country' => 'Germany',
            'mail_provider' => 'Resend', 'law' => 'English law; the courts of England.', 'price' => 'USD 49 per workspace per month', 'refund' => 'Unused days are refunded.', 'final' => false]]);
    }

    public function test_every_legal_page_opens_and_with_nothing_filled_shows_highlighted_gaps_and_a_banner_listing_them(): void
    {
        config(['site.legal' => array_fill_keys(array_keys(LegalFacts::FIELDS), null) + ['final' => false]]);
        foreach (['/terms', '/privacy', '/dpa'] as $path) {
            $html = $this->get($path)->assertOk()->assertSee('Draft.')->assertSee('not been reviewed by a lawyer')->assertSee('Still to be filled in by the operator')->getContent();
            $this->assertStringContainsString('class="legal-todo"', $html, $path);
            $this->assertStringContainsString('[to be confirmed:', $html, $path);
        }
    }

    public function test_filled_facts_appear_in_the_right_places_and_the_gaps_disappear(): void
    {
        $this->fill();
        $terms = $this->get('/terms')->assertOk()->getContent();
        foreach (['Corehives Ltd', '1 High Street, London', 'privacy@example.com', 'USD 49 per workspace per month', 'Unused days are refunded.', 'English law; the courts of England.'] as $fact) {
            $this->assertStringContainsString($fact, $terms);
        }
        $this->assertStringNotContainsString('to be confirmed', $terms);
        $privacy = $this->get('/privacy')->getContent();
        $this->assertStringContainsString('Hetzner', $privacy);
        $this->assertStringContainsString('Germany', $privacy);
        $this->assertStringContainsString('Resend', $privacy);
        $this->assertStringNotContainsString('to be confirmed', $privacy);
        $this->assertStringNotContainsString('Still to be filled in', $this->get('/dpa')->getContent());
    }

    public function test_the_draft_banner_goes_only_when_marked_final_and_everything_is_filled_in(): void
    {
        $this->fill(['final' => true]);
        $this->assertTrue(LegalFacts::final());
        $this->get('/terms')->assertOk()->assertDontSee('Draft.')->assertDontSee('not been reviewed by a lawyer');
        $this->get('/')->assertOk()->assertSee('>Terms<', false)->assertDontSee('Terms (draft)');

        $this->fill(['final' => true, 'law' => null]);
        $this->assertFalse(LegalFacts::final(), 'one missing fact keeps it a draft even if marked final');
        $this->get('/terms')->assertSee('Draft.')->assertSee('the governing law and courts');
        $this->fill(['final' => false]);
        $this->assertFalse(LegalFacts::final(), 'filled in but not marked final is still a draft');
    }

    public function test_facts_are_escaped_and_a_blank_value_counts_as_missing(): void
    {
        $this->fill(['entity' => '<script>alert(1)</script>', 'address' => '   ']);
        $html = $this->get('/terms')->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('its registered address', $html, 'whitespace only is not a value');
    }

    public function test_the_product_name_comes_from_config_so_a_rename_needs_no_text_edit(): void
    {
        config(['app.name' => 'Zebrafish']);
        $this->fill();
        foreach (['/terms', '/privacy', '/dpa'] as $path) {
            $html = $this->get($path)->getContent();
            $start = (int) strpos($html, 'class="wrap prose"');
            $body = substr($html, $start, (int) strpos($html, '</section>', $start) - $start);   // the legal text itself; the site header and footer are renamed with the rest of the website
            $this->assertStringContainsString('Zebrafish', $body, $path);
            $this->assertStringNotContainsString('Routewise', $body, $path);
            $this->assertStringContainsString('for Zebrafish', $html, $path.' meta description');
        }
    }

    public function test_the_pages_say_what_the_product_really_does_and_link_to_each_other(): void
    {
        $this->fill();
        $this->get('/terms')->assertSee('/dpa', false)->assertSee('/privacy', false)->assertSee('An automatic message never counts as an answer')->assertSee('read-only')->assertSee('30 days');
        $this->get('/privacy')->assertSee('Erased person')->assertSee('about 14 days')->assertSee('72 hours')->assertSee('/dpa', false)->assertSee('We do not sell personal data');
        $this->get('/dpa')->assertSee('sub-processors')->assertSee('72 hours')->assertSee('/terms', false);
    }

    public function test_legal_pages_are_in_the_sitemap_and_not_promoted(): void
    {
        config(['site.indexable' => true]);
        $xml = $this->get('/sitemap.xml')->getContent();
        foreach (['/terms', '/privacy', '/dpa'] as $p) {
            $this->assertStringContainsString($p.'</loc>', $xml);
        }
        $this->assertSame(1, preg_match('#/dpa</loc>.*?<priority>0\.2</priority>#s', $xml));
    }
}
