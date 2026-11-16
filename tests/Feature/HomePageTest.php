<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The home page follows the common CRM-site structure, stays honest, and reads without JavaScript. */
class HomePageTest extends TestCase
{
    public function test_every_section_is_server_rendered_and_every_tab_panel_is_in_the_page(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (['hm-hero', 'hm-strip', 'hm-statement', 'data-tabs', 'hm-bento', 'hm-who', 'ledger', 'hm-faq'] as $marker) {
            $this->assertStringContainsString($marker, $html, "Home page is missing: {$marker}");
        }
        foreach (['panel-score', 'panel-route', 'panel-respond', 'panel-record'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
    }

    public function test_the_rejected_simulation_is_gone(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringNotContainsString('data-room', $html);
        $this->assertFileDoesNotExist(resource_path('js/room.js'));
    }

    public function test_no_invented_customer_proof(): void
    {
        $html = strtolower($this->get('/')->getContent());

        foreach (['testimonial', 'trusted by', 'as seen in', '5 stars', 'customers love', 'rated 4', 'g2 '] as $claim) {
            $this->assertStringNotContainsString($claim, $html, "Home page must not claim: {$claim}");
        }
    }

    public function test_the_script_writes_text_only(): void
    {
        $js = file_get_contents(resource_path('js/site.js'));

        foreach (['innerHTML', 'insertAdjacentHTML', 'eval('] as $banned) {
            $this->assertStringNotContainsString($banned, $js);
        }
    }
}
