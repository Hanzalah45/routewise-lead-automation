<?php

namespace Tests\Feature;

use App\Models\CalendarFeed;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The private calendar address (read only, secret, own meetings only) and the installable-app files. */
class CalendarFeedAndAppTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
    }

    private function lead(string $first, array $o = []): Lead
    {
        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'email' => strtolower($first).'@x.example', 'email_normalized' => strtolower($first).'@x.example',
            'phone' => '+14155550123', 'consent' => true, 'score' => 1, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
    }

    private function meeting(Lead $lead, array $o = []): Meeting
    {
        return Meeting::create($o + ['lead_id' => $lead->id, 'title' => 'Quote visit', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'location' => 'Tenant, flat 4']);
    }

    private function makeUrl(User $u): string
    {
        $r = $this->actingAs($u)->post('/settings/calendar')->assertRedirect('/settings/calendar');

        return $r->getSession()->get('calendar_url');
    }

    // ---- making the address

    public function test_a_person_makes_an_address_that_is_shown_once_and_only_its_hash_is_stored(): void
    {
        $url = $this->makeUrl($this->member);
        $this->assertMatchesRegularExpression('#/calendar/[A-Za-z0-9]{48}\.ics$#', $url);
        $token = Str::between($url, '/calendar/', '.ics');
        $feed = CalendarFeed::sole();
        $this->assertSame(hash('sha256', $token), $feed->token_hash);
        $this->assertStringNotContainsString($token, json_encode($feed->toArray()));

        $this->actingAs($this->member)->withSession(['calendar_url' => $url])->get('/settings/calendar')->assertOk()->assertSee($url);
        $again = $this->actingAs($this->member)->get('/settings/calendar')->assertOk();
        $this->assertStringNotContainsString($token, $again->getContent(), 'the secret is not shown a second time');
        $again->assertSee('Your calendar address is');
    }

    public function test_making_a_new_address_stops_the_old_one(): void
    {
        $old = $this->makeUrl($this->member);
        $new = $this->makeUrl($this->member);
        $this->assertNotSame($old, $new);
        $this->assertSame(1, CalendarFeed::count());
        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk();
    }

    public function test_switching_it_off_stops_it_and_each_person_has_their_own(): void
    {
        $mine = $this->makeUrl($this->member);
        $hers = $this->makeUrl($this->admin);
        $this->actingAs($this->member)->delete('/settings/calendar')->assertRedirect('/settings/calendar');
        $this->get($mine)->assertNotFound();
        $this->get($hers)->assertOk();
        $this->assertSame(1, CalendarFeed::count());
    }

    public function test_viewers_may_have_one_too_and_guests_may_not_make_one(): void
    {
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->post('/settings/calendar')->assertRedirect('/settings/calendar');
        auth()->logout();
        $this->post('/settings/calendar')->assertRedirect('/login');
    }

    // ---- the file a calendar app reads

    public function test_the_feed_is_a_calendar_with_the_meeting_the_person_and_a_link_back_but_no_contact_details(): void
    {
        $lead = $this->lead('Priya');
        $m = $this->meeting($lead);
        $url = $this->makeUrl($this->admin);

        $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->assertHeader('Cache-Control', 'no-store, private');
        $ics = $r->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString("END:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('SUMMARY:Quote visit · Priya', $ics);
        $this->assertStringContainsString('UID:'.$m->uuid.'@', $ics);
        $this->assertStringContainsString('LOCATION:Tenant\, flat 4', $ics);
        $this->assertStringContainsString('URL:'.route('leads.show', $lead->uuid), $ics);
        $this->assertStringContainsString('REFRESH-INTERVAL', $ics);
        $this->assertStringNotContainsString('priya@x.example', $ics);
        $this->assertStringNotContainsString('+14155550123', $ics);
        $this->assertNotNull(CalendarFeed::sole()->last_used_at);
    }

    public function test_the_window_cancelled_meetings_and_the_cap(): void
    {
        $lead = $this->lead('Priya');
        $this->meeting($lead, ['title' => 'Soon']);
        $this->meeting($lead, ['title' => 'Cancelled one', 'status' => 'cancelled']);
        $this->meeting($lead, ['title' => 'Held already', 'status' => 'done']);
        $this->meeting($lead, ['title' => 'Too far', 'starts_at' => now()->addDays(120), 'ends_at' => now()->addDays(120)->addHour()]);
        $this->meeting($lead, ['title' => 'Long ago', 'starts_at' => now()->subDays(30), 'ends_at' => now()->subDays(30)->addHour()]);
        $this->meeting($lead, ['title' => 'Last week', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHour()]);

        $ics = $this->get($this->makeUrl($this->admin))->getContent();
        $this->assertStringContainsString('SUMMARY:Soon', $ics);
        $this->assertStringContainsString('SUMMARY:Last week', $ics);
        $this->assertStringContainsString('SUMMARY:Cancelled one', $ics);
        $this->assertStringContainsString('STATUS:CANCELLED', $ics, 'a cancelled meeting is marked so the calendar removes it');
        $this->assertStringNotContainsString('Held already', $ics);
        $this->assertStringNotContainsString('Too far', $ics);
        $this->assertStringNotContainsString('Long ago', $ics);
    }

    public function test_text_typed_by_people_cannot_inject_calendar_lines(): void
    {
        $lead = $this->lead("Evil\r\nEND:VEVENT\r\nBEGIN:VEVENT");
        $this->meeting($lead, ['title' => "Hello;\nATTENDEE:mailto:x@y.z", 'location' => "Here\r\nURL:http://evil.example"]);
        $ics = $this->get($this->makeUrl($this->admin))->getContent();
        $this->assertSame(1, preg_match_all('/^BEGIN:VEVENT$/m', $ics));
        $this->assertSame(1, preg_match_all('/^END:VEVENT$/m', $ics));
        $this->assertStringNotContainsString("\r\nATTENDEE:", $ics);
        $this->assertStringNotContainsString("\r\nURL:http://evil.example", $ics);
    }

    public function test_a_person_sees_only_the_meetings_they_may_open_in_the_app(): void
    {
        \App\Models\Setting::put('access.member_scope', 'own');
        $mine = $this->lead('Mine', ['owner_id' => $this->owner('Mona Member')->id, 'created_by' => $this->member->id]);
        $theirs = $this->lead('Theirs', ['owner_id' => $this->owner('Someone Else')->id]);
        $this->meeting($mine, ['title' => 'My visit']);
        $this->meeting($theirs, ['title' => 'Their visit']);

        $adminIcs = $this->get($this->makeUrl($this->admin))->getContent();
        $this->assertStringContainsString('Their visit', $adminIcs);
        $this->assertStringContainsString('My visit', $adminIcs);

        $memberIcs = $this->get($this->makeUrl($this->member))->getContent();
        $this->assertStringNotContainsString('Their visit', $memberIcs, 'the same visibility rule as the lists');
    }

    public function test_an_empty_calendar_is_still_a_valid_file(): void
    {
        $ics = $this->get($this->makeUrl($this->member))->assertOk()->getContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringNotContainsString('BEGIN:VEVENT', $ics);
    }

    // ---- who may read it

    public function test_wrong_short_odd_or_unknown_addresses_are_all_the_same_plain_404(): void
    {
        $this->makeUrl($this->member);
        foreach (['/calendar/'.str_repeat('a', 48).'.ics', '/calendar/short.ics', '/calendar/'.str_repeat('a', 49).'.ics', '/calendar/'.str_repeat('!', 48).'.ics', '/calendar/.ics'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/calendar/'.str_repeat('a', 48))->assertNotFound();
    }

    public function test_a_person_who_left_the_workspace_or_a_suspended_workspace_gets_nothing(): void
    {
        $url = $this->makeUrl($this->member);
        $this->get($url)->assertOk();

        $this->workspace->memberships()->where('user_id', $this->member->id)->update(['status' => 'removed']);
        $this->get($url)->assertNotFound();

        $this->workspace->memberships()->where('user_id', $this->member->id)->update(['status' => 'active']);
        $this->get($url)->assertOk();
        $this->workspace->forceFill(['status' => 'suspended'])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_one_workspaces_feed_never_contains_another_workspaces_meetings(): void
    {
        $this->meeting($this->lead('Local'), ['title' => 'Local visit']);
        $other = $this->makeWorkspace('Other Co');
        $this->inWorkspace($other, function () {
            $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('foreign')->id, 'first_name' => 'Foreign', 'consent' => true, 'score' => 1, 'tier' => 'warm',
                'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
            $this->meeting($lead, ['title' => 'Foreign visit']);
        });
        $ics = $this->get($this->makeUrl($this->admin))->getContent();
        $this->assertStringContainsString('Local visit', $ics);
        $this->assertStringNotContainsString('Foreign visit', $ics);
    }

    public function test_the_feed_address_is_rate_limited_and_never_cached(): void
    {
        $url = $this->makeUrl($this->member);
        $codes = [];
        for ($i = 0; $i < 125; $i++) {
            $codes[] = $this->get($url)->getStatusCode();
        }
        $this->assertContains(429, $codes);
        $this->assertSame(200, $codes[0]);
    }

    // ---- the installable app

    public function test_the_app_files_exist_and_are_consistent(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('Routewise', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/today', $manifest['start_url']);
        $purposes = [];
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
            [$w, $h] = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], $w.'x'.$h);
            $purposes[] = $icon['purpose'];
        }
        $this->assertContains('maskable', $purposes);
        foreach ($manifest['shortcuts'] as $s) {
            $this->assertStringStartsWith('/', $s['url']);
        }
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('pwa/apple-touch-icon.png'));
    }

    public function test_the_service_worker_caches_only_the_offline_page_never_customer_data(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("req.mode !== 'navigate'", $sw, 'only page navigations are touched');
        $this->assertStringContainsString("caches.match('/offline.html')", $sw);
        $this->assertStringNotContainsString('cache.put', $sw, 'no page or API answer is ever stored');
        $this->assertStringNotContainsString('/leads', $sw);
        preg_match("/const KEEP = \[(.*?)\]/s", $sw, $m);
        $this->assertStringNotContainsString('/today', $m[1]);
        $this->assertStringNotContainsString('/api', $m[1]);
    }

    public function test_signed_in_and_login_pages_link_the_manifest_and_icons(): void
    {
        $this->actingAs($this->member)->get('/today')->assertOk()->assertSee('rel="manifest"', false)->assertSee('apple-touch-icon', false)->assertSee('theme-color', false);
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('rel="manifest"', false);
    }

    public function test_the_calendar_and_phone_app_pages_open_for_every_role_and_are_in_the_settings_list(): void
    {
        foreach ([$this->admin, $this->member, User::factory()->viewer()->create()] as $u) {
            $this->actingAs($u)->get('/settings/calendar')->assertOk()->assertSee('My calendar');
            $this->actingAs($u)->get('/settings/phone-app')->assertOk()->assertSee('Install Routewise')->assertSee('Add to Home Screen');
            $this->actingAs($u)->get('/settings')->assertOk()->assertSee('My calendar')->assertSee('Phone app');
        }
    }
}
