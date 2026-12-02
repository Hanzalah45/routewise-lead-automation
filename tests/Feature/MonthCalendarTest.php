<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The month calendar: meetings and open follow-ups on a grid, in the workspace's own time zone, only for leads the person may open. */
class MonthCalendarTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(9, 0));
        $this->member = User::factory()->agent()->create();
        $this->lead = $this->lead('Emma');
    }

    private function lead(string $first, array $o = []): Lead
    {
        $email = Str::slug($first.'-'.Str::random(4)).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Anderson', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
    }

    private function meeting(Lead $lead, string $title, string $startsUtc, string $status = 'scheduled'): void
    {
        DB::table('meetings')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $lead->id, 'title' => $title, 'starts_at' => $startsUtc, 'ends_at' => date('Y-m-d H:i:s', strtotime($startsUtc) + 3600),
            'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function followUp(Lead $lead, string $dueUtc, string $kind = 'call', string $status = 'open'): void
    {
        DB::table('follow_ups')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $lead->id, 'kind' => $kind, 'due_at' => $dueUtc, 'note' => 'x', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_month_shows_meetings_and_open_follow_ups_on_their_days(): void
    {
        $this->meeting($this->lead, 'Site visit', '2026-12-15 10:00:00');
        $this->meeting($this->lead, 'Cancelled visit', '2026-12-16 10:00:00', 'cancelled');
        $this->followUp($this->lead, '2026-12-15 14:30:00', 'call');
        $this->followUp($this->lead, '2026-12-17 09:00:00', 'email', 'done');
        $this->meeting($this->lead, 'January visit', '2027-01-20 10:00:00');

        $r = $this->actingAs($this->member)->get('/calendar?month=2026-12&day=2026-12-15')->assertOk();
        $r->assertSee('December 2026')->assertSee('Site visit')->assertSee('Call')->assertSee('Emma Anderson')->assertSee('Tuesday 15 December')
            ->assertDontSee('Cancelled visit')->assertDontSee('January visit');
        $days = $r->viewData('days');
        $this->assertSame(['2026-12-15'], array_keys($days), 'a cancelled meeting, a done follow-up and next month do not appear');
        $this->assertSame(['Site visit', 'Call'], array_column($days['2026-12-15'], 'title'), 'in time order');
    }

    public function test_a_day_is_the_workspaces_day_not_the_servers(): void
    {
        $this->workspace->update(['timezone' => 'Asia/Karachi']);   // UTC+5
        $this->meeting($this->lead, 'Late call', '2026-12-15 20:30:00');   // 01:30 on the 16th in Karachi

        $days = $this->actingAs($this->member)->get('/calendar?month=2026-12')->assertOk()->viewData('days');
        $this->assertSame(['2026-12-16'], array_keys($days));
        $this->assertSame('01:30', $days['2026-12-16'][0]['at']->format('H:i'));
    }

    public function test_navigation_defaults_and_bad_input_never_break_the_page(): void
    {
        $page = $this->actingAs($this->member)->get('/calendar')->assertOk();
        $page->assertSee('December 2026');
        $this->assertSame(['2026-11', '2027-01'], [$page->viewData('prev'), $page->viewData('next')]);

        foreach (['/calendar?month=2026-13', '/calendar?month=abc', '/calendar?month[]=1', '/calendar?month=1800-01', '/calendar?day=2026-02-31', '/calendar?day[]=x', '/calendar?month=2026-12&day=2030-01-01'] as $url) {
            $this->actingAs($this->member)->get($url)->assertOk();
        }
        $this->actingAs($this->member)->get('/calendar?month=2027-02')->assertOk()->assertSee('February 2027');
    }

    public function test_someone_who_only_sees_their_own_leads_only_sees_their_own_items(): void
    {
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();
        $theirs = $this->lead('Theirs', ['owner_id' => $this->owner('Someone Else')->id]);
        $this->meeting($theirs, 'Private meeting', '2026-12-15 10:00:00');

        $this->actingAs($this->member)->get('/calendar?month=2026-12')->assertOk()->assertDontSee('Private meeting');
        $this->actingAs(User::factory()->admin()->create())->get('/calendar?month=2026-12&day=2026-12-15')->assertOk()->assertSee('Private meeting');
    }

    public function test_signed_out_visitors_are_sent_to_sign_in_and_the_links_exist(): void
    {
        $this->get('/calendar')->assertRedirect();
        $this->actingAs($this->member)->get('/meetings')->assertSee('month calendar');
        $this->actingAs($this->member)->get('/settings')->assertSee(route('calendar.month'), false);
    }
}
