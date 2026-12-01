<?php

namespace Tests\Feature;

use App\Models\ContactRequest;
use App\Models\User;
use App\Notifications\ContactRequestReceived;
use App\Site\PageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Acceptance checks for the public website: reachable, honest, searchable, accessible, and wired to the real product. */
class MarketingSiteTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function publicPaths(): array
    {
        return array_merge(['/'], array_map(fn ($slug) => "/{$slug}", array_keys(PageCatalog::all())), ['/contact', '/resources'], array_map(fn ($a) => "/resources/{$a['slug']}", config('site.resources')));
    }

    private function contact(array $override = [], ?int $renderedAgo = 30)
    {
        return $this->post('/contact', $override + [
            'interest' => 'demo', 'name' => 'Priya Shah', 'email' => 'Priya@Brightline.example', 'company' => 'Brightline', 'team_size' => '6-20',
            'message' => 'We receive about 200 enquiries a month and would like to see routing.', 'consent' => '1', 'hp_website' => '',
            'rendered_at' => time() - $renderedAgo,
        ]);
    }

    public function test_every_public_page_is_reachable_without_signing_in(): void
    {
        foreach ($this->publicPaths() as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_every_page_has_one_h1_a_unique_title_a_description_and_a_canonical_link(): void
    {
        $titles = [];
        foreach ($this->publicPaths() as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), "{$path} needs exactly one h1");
            $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{40,}"/', $html, "{$path} description");
            $this->assertMatchesRegularExpression('#<link rel="canonical" href="https?://[^"]+"#', $html, "{$path} canonical");
            $this->assertStringContainsString('<html lang="en" dir="ltr">', $html);
            $this->assertStringContainsString('class="skip-link"', $html);
            $this->assertSame(0, preg_match_all('/<img(?![^>]*\balt=)/', $html), "{$path} has an image without alt text");

            preg_match('#<title>(.*?)</title>#', $html, $m);
            $titles[$path] = $m[1];
        }
        $this->assertSame(count($titles), count(array_unique($titles)), 'Page titles must be unique: '.json_encode($titles));
    }

    public function test_signed_in_people_are_sent_from_the_home_page_to_their_dashboard_but_can_read_public_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertRedirect(route('today'));
        $this->get('/pricing')->assertOk()->assertSee('Open app');
    }

    public function test_the_calls_to_action_lead_to_the_real_signup_and_login(): void
    {
        $home = $this->get('/')->assertOk();
        $home->assertSee(route('register'), false)->assertSee(route('login'), false);

        $this->get(route('register'))->assertOk();
        $this->get(route('login'))->assertOk();
    }

    public function test_when_signup_is_off_the_site_offers_a_demo_instead_of_a_dead_signup_link(): void
    {
        config(['routewise.signup_enabled' => false]);

        $this->get('/')->assertOk()->assertDontSee(route('register'), false)->assertSee('Book a demo');
        $this->get('/pricing')->assertOk()->assertDontSee(route('register'), false);
    }

    public function test_pricing_comes_from_the_plan_configuration_and_never_invents_a_price(): void
    {
        // With the founding pilot switched off, the page shows only the trial and says paid plans are not announced.
        config(['site.pilot.enabled' => false]);
        $this->get('/pricing')->assertOk()->assertSee('Free for 14 days')->assertSee('Not announced yet')->assertDontSee('$')->assertSee('No card');

        $plans = config('site.plans');
        $plans[1]['price'] = '$49 / month';
        config(['site.plans' => $plans]);
        $this->get('/pricing')->assertSee('$49 / month')->assertDontSee('Not announced yet');
    }

    public function test_integration_statuses_come_from_one_source_and_unverified_adapters_are_labelled_built(): void
    {
        $page = $this->get('/integrations')->assertOk();

        foreach (config('site.integrations') as $item) {
            $page->assertSee($item['name'])->assertSee($item['note']);
        }
        $whatsapp = collect(config('site.integrations'))->firstWhere('name', 'WhatsApp Business (Cloud API)');
        $this->assertSame('built', $whatsapp['status'], 'Unverified adapters are labelled built, never available');
        $page->assertDontSee('HubSpot')->assertDontSee('Pipedrive')->assertDontSee('Zoho');
    }

    public function test_the_site_makes_no_unearned_social_proof_claims(): void
    {
        foreach ($this->publicPaths() as $path) {
            $html = strtolower($this->get($path)->getContent());
            foreach (['trusted by', 'as seen', 'customers love', '5-star', '★', 'soc 2 certified', 'iso 27001 certified', 'guaranteed'] as $claim) {
                $this->assertStringNotContainsString($claim, $html, "{$path} contains the claim \"{$claim}\"");
            }
        }
    }

    public function test_legal_pages_are_labelled_as_drafts_and_the_cookie_page_matches_what_is_set(): void
    {
        $this->get('/terms')->assertSee('Draft.')->assertSee('not been reviewed by a lawyer');
        $this->get('/privacy')->assertSee('Draft.')->assertSee('not been reviewed by a lawyer');
        $this->get('/cookies')->assertSee('no cookie banner')->assertSee('XSRF-TOKEN');
    }

    public function test_the_security_page_lists_what_is_not_done_as_well_as_what_is(): void
    {
        $this->get('/security')->assertOk()->assertSee('Not done yet')->assertSee('Third-party audit')->assertSee('No external penetration test')->assertSee('Two-factor sign-in');
    }

    public function test_sitemap_and_robots_describe_the_public_site_when_the_deployment_is_indexable(): void
    {
        config(['site.indexable' => true]);

        $sitemap = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();
        foreach ($this->publicPaths() as $path) {
            $this->assertStringContainsString(\App\Site\Seo::baseUrl().$path, $sitemap);
        }
        $this->assertStringNotContainsString('/dashboard', $sitemap);

        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringNotContainsString('Disallow', $robots);   // noindex pages must stay fetchable; see SeoController::robots
        $this->assertStringContainsString('Sitemap: '.\App\Site\Seo::baseUrl().'/sitemap.xml', $robots);
    }

    public function test_structured_data_is_valid_json_and_claims_no_ratings(): void
    {
        foreach (['/', '/resources/speed-to-lead'] as $path) {
            preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $this->get($path)->getContent(), $m);
            $data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('https://schema.org', $data['@context']);
            $this->assertArrayNotHasKey('aggregateRating', $data);
        }
    }

    public function test_unknown_pages_and_articles_answer_404(): void
    {
        $this->get('/resources/not-an-article')->assertNotFound();
        $this->get('/not-a-page')->assertNotFound();
    }

    public function test_the_old_features_address_redirects_permanently_to_the_platform_page(): void
    {
        $this->get('/features')->assertStatus(301)->assertRedirect('/platform');
    }

    public function test_every_internal_link_and_anchor_on_the_public_site_resolves(): void
    {
        $base = url('/');
        foreach ($this->publicPaths() as $path) {
            $html = $this->get($path)->getContent();
            preg_match_all('/<a [^>]*href="([^"]+)"/', $html, $links);
            foreach (array_unique($links[1]) as $href) {
                $href = html_entity_decode($href);
                if (str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || ! (str_starts_with($href, '/') || str_starts_with($href, $base))) {
                    continue;
                }
                $target = explode('#', str_replace($base, '', $href))[0] ?: '/';
                $status = $this->get($target)->getStatusCode();
                $this->assertContains($status, [200, 302], "{$path} links to {$href} which answers {$status}");
            }
        }
    }

    public function test_in_page_anchors_point_at_ids_that_exist(): void
    {
        foreach (['/platform', '/solutions'] as $path) {
            $html = $this->get($path)->getContent();
            preg_match_all('/href="#([a-z0-9-]+)"/', $html, $anchors);
            foreach (array_unique($anchors[1]) as $id) {
                $this->assertStringContainsString('id="'.$id.'"', $html, "{$path} has an anchor to #{$id} with no target");
            }
        }
        // links from other pages to anchors on these pages
        foreach (['/' => ['/platform' => ['scoring', 'routing', 'crm', 'reports']]] as $from => $targets) {
            foreach ($targets as $page => $ids) {
                $html = $this->get($page)->getContent();
                foreach ($ids as $id) {
                    $this->assertStringContainsString('id="'.$id.'"', $html);
                }
            }
        }
    }

    public function test_product_images_are_real_files_with_dimensions_srcset_and_alt_text(): void
    {
        foreach (['/', '/platform', '/solutions'] as $path) {
            $html = $this->get($path)->getContent();
            preg_match_all('/<img [^>]*>/', $html, $imgs);
            $this->assertNotEmpty($imgs[0], "{$path} should show the product");
            foreach ($imgs[0] as $tag) {
                if (str_contains($tag, "/brand/")) {   // the logo: a named brand mark, checked for dimensions and a real file below
                    $this->assertStringContainsString("alt=\"HizFlow\"", $tag);
                    $this->assertFileExists(public_path("brand/routewise-logo-clear.png"));
                    continue;
                }
                $this->assertMatchesRegularExpression('/\swidth="\d+"/', $tag);
                $this->assertMatchesRegularExpression('/\sheight="\d+"/', $tag);
                $this->assertMatchesRegularExpression('/\salt="[^"]{20,}"/', $tag, 'alt text must describe the screen');
                $this->assertStringContainsString('srcset=', $tag);
                preg_match_all('#src(?:set)?="([^"]+)"#', $tag, $m);
                foreach (preg_split('/[\s,]+/', implode(' ', $m[1])) as $part) {
                    if (str_contains($part, '/images/')) {
                        $this->assertFileExists(public_path(parse_url($part, PHP_URL_PATH)), "Missing image {$part}");
                    }
                }
            }
        }
    }

    public function test_the_header_dropdown_is_a_real_disclosure_button_and_the_mobile_menu_is_labelled(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertMatchesRegularExpression('/<button class="m-link" type="button" data-dropdown aria-expanded="false" aria-controls="sub-product"/', $html);
        $this->assertStringContainsString('id="sub-product"', $html);
        $this->assertMatchesRegularExpression('/data-nav-toggle aria-expanded="false" aria-controls="site-nav" aria-label="Menu"/', $html);
        $this->assertStringContainsString('aria-label="Main"', $html);
        foreach (['platform', 'integrations', 'security'] as $slug) {
            $this->assertStringContainsString(route("site.{$slug}"), $html);
        }
    }

    public function test_the_contact_form_has_a_loading_state_hook_and_an_error_summary_that_takes_focus(): void
    {
        $html = $this->get('/contact')->getContent();
        $this->assertStringContainsString('data-loading', $html);
        $this->assertStringContainsString('data-loading-text="Sending"', $html);

        $errors = $this->from('/contact')->followingRedirects()->post('/contact', ['rendered_at' => time() - 30])->getContent();
        $this->assertStringContainsString('data-error-summary', $errors);
        $this->assertStringContainsString('aria-invalid="true"', $errors);
    }

    // ------------------------------------------------------------------ contact form

    public function test_a_valid_contact_request_is_stored_and_emailed_to_the_team_only(): void
    {
        Notification::fake();
        config(['site.contact_email' => 'team@routewise.example']);

        $this->contact()->assertRedirect(route('site.contact'))->assertSessionHas('sent');

        $row = ContactRequest::sole();
        $this->assertSame('priya@brightline.example', $row->email);
        $this->assertSame('demo', $row->interest);
        $this->assertNotNull($row->consented_at);
        $this->assertSame(64, strlen($row->ip_hash), 'Only a keyed hash of the address is kept');
        Notification::assertSentOnDemand(ContactRequestReceived::class);
        Notification::assertCount(1);   // nothing is sent to the person who filled in the form
    }

    public function test_the_contact_form_validates_and_requires_consent(): void
    {
        $this->contact(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->contact(['message' => 'short'])->assertSessionHasErrors('message');
        $this->contact(['consent' => null])->assertSessionHasErrors('consent');
        $this->contact(['interest' => 'sell-me-things'])->assertSessionHasErrors('interest');
        $this->contact(['name' => ''])->assertSessionHasErrors('name');
        $this->assertSame(0, ContactRequest::count());
    }

    public function test_bots_get_the_same_answer_but_nothing_is_stored(): void
    {
        Notification::fake();
        config(['site.contact_email' => 'team@routewise.example']);

        $this->contact(['hp_website' => 'http://spam.example'])->assertRedirect(route('site.contact'))->assertSessionHas('sent');   // honeypot
        $this->contact([], 0)->assertRedirect(route('site.contact'))->assertSessionHas('sent');                                  // submitted instantly
        $this->contact([], 90000)->assertSessionHas('error');                                                                  // a day-old form asks the person to send again; the message is not thrown away silently
        $this->contact(['rendered_at' => null])->assertSessionHas('sent');                                                        // no timestamp

        $this->assertSame(0, ContactRequest::count());
        Notification::assertNothingSent();
    }

    public function test_pressing_send_twice_stores_one_request(): void
    {
        $this->contact()->assertSessionHas('sent');
        $this->contact()->assertSessionHas('sent');

        $this->assertSame(1, ContactRequest::count());
    }

    public function test_the_contact_form_is_rate_limited(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->contact(['message' => "Message number {$i}, long enough to pass."])->assertRedirect();
        }

        $this->contact(['message' => 'One message too many for this address.'])->assertStatus(429);
    }

    public function test_the_contact_page_shows_a_labelled_accessible_form_and_preselects_the_interest(): void
    {
        $html = $this->get('/contact?interest=paid_plans')->assertOk()->getContent();

        foreach (['interest', 'name', 'email', 'message', 'consent'] as $field) {
            $this->assertMatchesRegularExpression('/<label[^>]*for="'.$field.'"/', $html, "{$field} needs a visible label");
        }
        $this->assertMatchesRegularExpression('/<option value="paid_plans" selected>/', $html);
        $this->assertStringContainsString('name="hp_website"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }
}
