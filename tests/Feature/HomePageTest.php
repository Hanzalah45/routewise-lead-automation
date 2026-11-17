<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The home page shows a live product story, tells visitors nothing about build status, and reads without JavaScript. */
class HomePageTest extends TestCase
{
    public function test_the_sections_are_server_rendered_in_order_with_the_finished_demo(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $positions = [];
        foreach (['Every enquiry gets an owner','Enquiries arrive from', 'A missed enquiry is a missed booking', 'The moment it arrives', 'A deadline starts', 'Who it came from', 'See whether your team', 'From enquiry to', 'Different work', 'What people ask', 'See your own enquiries on the clock'] as $marker) {
            $pos = strpos($html, $marker);
            $this->assertNotFalse($pos, "Home page is missing: {$marker}");
            $positions[] = $pos;
        }
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'The sections must stay in story order.');
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html));
        $this->assertStringContainsString('data-demo data-step="5"', $html);          // the finished state is in the HTML
        foreach (['p-clinic', 'p-home', 'p-salon', 'p-property'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
    }

    public function test_pricing_shows_the_trial_and_the_founding_pilot(): void
    {
        $this->get('/')->assertOk()->assertSee('Try it free')->assertSee('Founding pilot')->assertSee('USD 49 a month per workspace');

        config(['site.pilot.enabled' => false]);
        $this->get('/')->assertOk()->assertDontSee('Founding pilot');
    }

    public function test_the_founder_note_appears_only_after_the_owner_approves_it(): void
    {
        config(['site.founder.approved' => false]);
        $this->get('/')->assertOk()->assertDontSee('From the team')->assertDontSee('Why we are starting with a small pilot');

        config(['site.founder.approved' => true,'site.founder.photo' => null]);
        $html =$this->get('/')->assertOk()->assertSee('From the team')->assertSee('Why we are starting with a small pilot')->assertSee('CTO and co-founder, CoreHives')->getContent();
        $this->assertStringNotContainsString('pv-founder-photo', $html);                   // no photo until a real one is set

        config(['site.founder.photo' => 'images/founder/hanzalah.jpg']);
        $this->get('/')->assertOk()->assertSee('pv-founder-photo', false)->assertSee('images/founder/hanzalah.jpg', false);
    }

    public function test_customer_logos_and_quotes_appear_only_when_a_real_approved_entry_exists(): void
    {
        $this->get('/')->assertOk()->assertDontSee('In their words')->assertDontSee('Used by');

        config(['site.testimonials' => [
            ['quote' => 'Approved quote text', 'name' => 'Real Person', 'role' => 'Owner', 'business' => 'Real Clinic', 'approved' => true],
            ['quote' => 'Draft quote not approved', 'name' => 'Someone', 'role' => 'Owner', 'business' => 'Other', 'approved' => false],
        ]]);
        config(['site.customer_logos' => [['name' => 'Real Clinic', 'logo' => 'brand/routewise-logo-clear.png']]]);

        $this->get('/')->assertOk()->assertSee('In their words')->assertSee('Approved quote text')->assertDontSee('Draft quote not approved')->assertSee('Used by');
    }

    public function test_the_design_preview_never_shows_outside_a_local_machine(): void
    {
        $this->get('/?preview=1')->assertOk()->assertDontSee('Design preview')->assertDontSee('Your logo here')->assertDontSee('In their words');

        $this->app['env'] = 'local';
        $this->get('/?preview=1')->assertOk()->assertSee('Your logo here')->assertSee('Design preview only');
    }

    public function test_the_walkthrough_button_follows_the_video_file(): void
    {
        $html = $this->get('/')->getContent();
        $exists = file_exists(public_path('videos/portal-tour.mp4'));

        $this->assertSame($exists, str_contains($html, 'data-video-open'));
        $this->assertSame($exists, str_contains($html, 'dialog class="pv-dialog"'));
    }

    public function test_visitors_are_not_shown_build_status_labels(): void
    {
        $html = strtolower($this->get('/')->getContent());

        foreach (['works today', 'built, never run', 'never run live', 'not yet', 'planned', 'built but', 'made-up'] as $label) {
            $this->assertStringNotContainsString($label, $html, "Home page must not show: {$label}");
        }
        $this->assertSame(0, preg_match('/demo data(?!-)/', $html), 'Home page must not say "demo data".');
    }

    public function test_no_invented_customer_proof(): void
    {
        $html = strtolower($this->get('/')->getContent());

        foreach (['testimonial', 'trusted by', 'as seen in', '5 stars', 'customers love', 'rated 4', 'g2 '] as $claim) {
            $this->assertStringNotContainsString($claim, $html, "Home page must not claim: {$claim}");
        }
    }

    public function test_the_scripts_write_text_only(): void
    {
        foreach (['site.js', 'home.js'] as $file) {
            $js = file_get_contents(resource_path("js/{$file}"));
            foreach (['innerHTML', 'insertAdjacentHTML', 'eval('] as $banned) {
                $this->assertStringNotContainsString($banned, $js, "{$file} uses {$banned}");
            }
        }
    }
}
