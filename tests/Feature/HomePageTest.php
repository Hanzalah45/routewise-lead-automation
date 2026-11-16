<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The home page tells the story of one enquiry, stays honest, and reads without JavaScript. */
class HomePageTest extends TestCase
{
    public function test_the_story_sections_are_server_rendered_in_order(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $positions = [];
        foreach (['A new enquiry just arrived', 'What goes wrong', 'One enquiry, start to finish', 'Who gets it, and why', 'The deadline and the backup', 'Where it all lands', 'What the owner can see', 'For your kind of business', 'What works today', 'See a real enquiry go through it'] as $marker) {
            $pos = strpos($html, $marker);
            $this->assertNotFalse($pos, "Home page is missing: {$marker}");
            $positions[] = $pos;
        }
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'The sections must stay in story order.');
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
    }

    public function test_the_example_is_labelled_and_the_template_patterns_are_gone(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('Example record, made-up clinic', $html);
        $this->assertStringContainsString('with demo data', $html);
        foreach (['hm-pill', 'hm-bento', 'hm-tabs', 'hm-faq', 'data-room', 'data-tabs'] as $removed) {
            $this->assertStringNotContainsString($removed, $html, "Template pattern still present: {$removed}");
        }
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
