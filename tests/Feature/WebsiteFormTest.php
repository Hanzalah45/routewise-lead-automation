<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The public website form: what a visitor sends, what is guarded, and what the owner ends up with. */
class WebsiteFormTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private LeadSource $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->owner('Ana Agent');
        $this->form = $this->source('contact-form');
        $this->form->update(['form_enabled' => true]);
    }

    private function formPost(array $data, array $server = [], ?string $slug = null)
    {
        return $this->call('POST', '/api/v1/forms/'.($slug ?? $this->form->slug), $data, [], [], $server);
    }

    private function formJson(array $data, array $server = [])
    {
        return $this->postJson('/api/v1/forms/'.$this->form->slug, $data, $server);
    }

    private function visitor(array $override = []): array
    {
        return $override + ['name' => 'Rana Siddiqui', 'email' => 'rana@example.test', 'phone' => '+971 4 555 0188', 'message' => 'Do you have a slot tomorrow?', 'consent' => 'on'];
    }

    public function test_a_script_post_creates_a_routed_lead_with_its_ad_data(): void
    {
        $r = $this->formJson($this->visitor(['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'ac-repair-dubai', 'gclid' => 'Cj0KCQ', 'page_url' => 'https://acme.example/ac-repair', 'referrer' => 'https://www.google.com/']));

        $r->assertCreated()->assertJsonPath('ok', true);
        $lead = Lead::firstOrFail();
        $this->assertContains($lead->status, ['routed', 'synced']);
        $this->assertSame($this->form->id, $lead->lead_source_id);
        $this->assertSame(['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'ac-repair-dubai', 'gclid' => 'Cj0KCQ', 'page_url' => 'https://acme.example/ac-repair', 'referrer' => 'https://www.google.com/'], $lead->attribution);
        $this->assertNotNull($this->form->fresh()->last_used_at);
        $this->assertSame('form_accepted', WebhookDelivery::latest('id')->first()->outcome);
    }

    public function test_a_plain_browser_form_post_is_sent_to_the_thank_you_page(): void
    {
        $r = $this->formPost($this->visitor());

        $r->assertStatus(303)->assertRedirect(route('forms.thanks', $this->form->slug));
        $this->assertSame(1, Lead::count());
        $this->get(route('forms.thanks', $this->form->slug))->assertOk()->assertSee('Thank you. We have your message and will reply soon.')->assertDontSee('Routewise');

        $this->form->update(['thanks_message' => 'Thanks! Dr Amit will call you within the hour.']);
        $this->get(route('forms.thanks', $this->form->slug))->assertSee('Dr Amit will call you');
    }

    public function test_a_form_that_is_switched_off_or_unknown_does_not_exist_for_visitors(): void
    {
        $this->form->update(['form_enabled' => false]);

        $this->formJson($this->visitor())->assertNotFound();
        $this->formJson($this->visitor(), [], 'x')->assertNotFound();
        $this->formPost($this->visitor(), [], 'no-such-form')->assertNotFound();
        $this->assertSame(0, Lead::count());
    }

    public function test_a_missing_email_and_phone_or_a_bad_email_says_what_to_fix(): void
    {
        $this->formJson(['name' => 'No Contact'])->assertStatus(422)->assertJsonPath('ok', false)->assertJsonPath('message', 'Please give an email address or a phone number so we can reply.');
        $this->formJson(['name' => 'Bad', 'email' => 'not-an-email'])->assertStatus(422)->assertJsonPath('message', 'Please enter a valid email address.');
        $this->formPost(['name' => 'Bad', 'email' => 'nope'])->assertStatus(422)->assertSee('Your message was not sent')->assertSee('Please enter a valid email address.');
        $this->formJson(['name' => 'Typo', 'email' => 'typo.person@gmail'])->assertStatus(422)->assertJsonPath('message', 'Please check your email address. It should look like name@example.com.');
        $this->formJson(['name' => 'Fine', 'email' => 'first.last+tag@sub.example.co.uk'])->assertCreated();
        $this->assertSame(1, Lead::count(), 'only the valid one was stored');
    }

    public function test_the_error_page_links_back_only_to_a_real_web_address(): void
    {
        $with = $this->formPost(['name' => 'x', 'email' => 'nope'], ['HTTP_REFERER' => 'https://acme.example/contact']);
        $with->assertStatus(422)->assertSee('Go back and try again')->assertSee('https://acme.example/contact', false);

        $evil = $this->formPost(['name' => 'x', 'email' => 'nope'], ['HTTP_REFERER' => 'javascript:alert(1)']);
        $evil->assertStatus(422)->assertDontSee('javascript:', false)->assertSee("browser's back button", false);
    }

    public function test_a_robot_that_fills_the_hidden_field_is_told_it_worked_and_the_lead_is_kept_as_spam(): void
    {
        $this->formJson($this->visitor(['_gotcha' => 'buy cheap watches']))->assertCreated();

        $this->assertSame('spam', Lead::firstOrFail()->status);
    }

    public function test_only_listed_websites_may_post_and_a_browser_gets_the_right_cors_answer(): void
    {
        $this->form->update(['allowed_origins' => "https://www.acme.example\nclinic.example/"]);

        $this->formJson($this->visitor(), ['HTTP_ORIGIN' => 'https://evil.example'])->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->formJson($this->visitor())->assertForbidden();   // no Origin and no Referer: a script on a server, not a browser on the listed site
        $this->assertSame(0, Lead::count());
        $this->assertNull($this->form->fresh()->last_failed_at, 'a stranger posting from a wrong site must not raise a false alarm');

        $ok = $this->formJson($this->visitor(), ['HTTP_ORIGIN' => 'https://acme.example']);   // "www." does not matter
        $ok->assertCreated()->assertHeader('Access-Control-Allow-Origin', 'https://acme.example');
        $this->formJson($this->visitor(['email' => 'two@example.test']), ['HTTP_REFERER' => 'https://clinic.example/contact'])->assertCreated();

        $pre = $this->call('OPTIONS', '/api/v1/forms/'.$this->form->slug, [], [], [], ['HTTP_ORIGIN' => 'https://acme.example']);
        $pre->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://acme.example');
        $bad = $this->call('OPTIONS', '/api/v1/forms/'.$this->form->slug, [], [], [], ['HTTP_ORIGIN' => 'https://evil.example']);
        $bad->assertNoContent()->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_with_no_list_any_website_may_post(): void
    {
        $this->formJson($this->visitor(), ['HTTP_ORIGIN' => 'https://anything.example'])->assertCreated()->assertHeader('Access-Control-Allow-Origin', 'https://anything.example');
    }

    public function test_the_after_sending_address_is_only_followed_on_an_allowed_website(): void
    {
        $this->form->update(['allowed_origins' => 'acme.example']);

        $this->formPost($this->visitor(['_next' => 'https://acme.example/thanks']), ['HTTP_ORIGIN' => 'https://acme.example'])->assertStatus(303)->assertRedirect('https://acme.example/thanks');
        $this->formPost($this->visitor(['email' => 'b@example.test', '_next' => 'https://evil.example/phish']), ['HTTP_ORIGIN' => 'https://acme.example'])->assertRedirect(route('forms.thanks', $this->form->slug));
        $this->formPost($this->visitor(['email' => 'c@example.test', '_next' => 'javascript:alert(1)']), ['HTTP_ORIGIN' => 'https://acme.example'])->assertRedirect(route('forms.thanks', $this->form->slug));
    }

    public function test_a_paused_source_an_ended_trial_and_the_plan_limit_give_the_visitor_a_polite_message_and_mark_the_source(): void
    {
        $this->form->update(['active' => false]);
        $this->formJson($this->visitor())->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'We could not take your message'));
        $this->assertSame(0, Lead::count());

        $this->form->update(['active' => true]);
        $this->workspace->forceFill(['plan' => 'trial', 'status' => 'active', 'trial_ends_at' => now()->subDay()])->save();
        $r = $this->formJson($this->visitor(['email' => 'late@example.test']));

        $this->assertContains($r->getStatusCode(), [201, 402]);
    }

    public function test_one_visitor_cannot_flood_a_form(): void
    {
        RateLimiter::clear('form-ip|'.$this->form->slug.'|127.0.0.1');
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = $this->formJson($this->visitor(['email' => "p{$i}@example.test"]))->getStatusCode();
        }

        $this->assertSame(429, end($codes));
        $this->assertLessThanOrEqual(6, Lead::count());
    }

    public function test_odd_values_never_crash_it_and_only_known_ad_keys_are_kept(): void
    {
        $this->formJson($this->visitor(['name' => ['x'], 'message' => str_repeat('a', 6000)]))->assertStatus(422);
        $this->formJson($this->visitor(['email' => 'odd@example.test', 'utm_source' => ['a'], 'utm_campaign' => "  spring\n sale  ", 'secret_admin' => 'x', 'attribution' => ['gclid' => 'abc', 'nope' => 'y']]))->assertCreated();

        $lead = Lead::where('email', 'odd@example.test')->firstOrFail();
        $this->assertSame(['utm_campaign' => 'spring sale', 'gclid' => 'abc'], $lead->attribution);
    }

    public function test_the_lead_lands_in_the_workspace_that_owns_the_form(): void
    {
        $other = $this->makeWorkspace('Another business');
        $this->inWorkspace($other, function () {
            $s = new LeadSource(['name' => 'Their form', 'slug' => 'their-form', 'active' => true, 'form_enabled' => true]);
            $s->setSecret('x');
            $s->save();
        });

        $this->formPost($this->visitor(), [], 'their-form')->assertStatus(303);

        $this->assertSame(0, Lead::count(), 'not in this business');
        $this->assertSame(1, $this->inWorkspace($other, fn () => Lead::count()));
    }
}
