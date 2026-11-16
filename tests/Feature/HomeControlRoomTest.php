<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The home page simulation must stay honest: labelled as a simulation, readable without JavaScript, no invented proof. */
class HomeControlRoomTest extends TestCase
{
    public function test_the_home_page_shows_a_labelled_simulation_that_reads_without_javascript(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('data-room', $html);
        $this->assertStringContainsString('Simulation', $html);
        $this->assertStringContainsString('made-up', $html);
        $this->assertStringContainsString('Deadline missed', $html);              // the finished example is server-rendered
        $this->assertStringContainsString('The miss stays on the record', $html);
    }

    public function test_the_page_has_no_invented_customer_proof(): void
    {
        $html = strtolower($this->get('/')->getContent());

        foreach (['testimonial', 'trusted by', 'as seen in', '★', '5 stars', 'customers love'] as $claim) {
            $this->assertStringNotContainsString($claim, $html, "Home page must not claim: {$claim}");
        }
    }

    public function test_the_simulation_script_never_writes_html(): void
    {
        $js = file_get_contents(resource_path('js/room.js'));

        $this->assertStringNotContainsString('innerHTML', $js);
        $this->assertStringNotContainsString('insertAdjacentHTML', $js);
        $this->assertStringNotContainsString('eval(', $js);
    }
}
