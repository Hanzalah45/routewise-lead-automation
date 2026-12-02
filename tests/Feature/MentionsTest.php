<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Leads\Mentions;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Telling a teammate about a lead from a note: only people who may open the lead are told, and it is all or nothing. */
class MentionsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $mona;
    private User $mia;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mona = User::factory()->agent()->create(['name' => 'Mona Member', 'email' => 'mona@team.example']);
        $this->mia = User::factory()->manager()->create(['name' => 'Mia Manager', 'email' => 'mia@team.example']);
        $this->lead = $this->lead();
    }

    private function lead(array $o = []): Lead
    {
        $email = 'p'.Str::random(5).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function note(array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->mona)->post("/leads/{$this->lead->uuid}/note", $data);
    }

    public function test_a_note_can_tell_a_teammate_who_gets_an_email_with_the_note_and_a_link(): void
    {
        $this->note(['body' => 'Please call Emma before 5pm', 'mention' => $this->mia->id])->assertRedirect()->assertSessionHas('status', 'Note saved. Mia Manager will be told.');

        $event = $this->lead->events()->where('type', 'note')->firstOrFail();
        $this->assertSame('Please call Emma before 5pm', $event->message);
        $this->assertSame(['by' => 'Mona Member', 'mention' => 'Mia Manager', 'mention_user_id' => $this->mia->id], $event->meta);

        $mail = OutboxMessage::firstOrFail();
        $this->assertSame(['email', 'mia@team.example', 'Mona Member mentioned you on Emma Anderson', $this->lead->id], [$mail->channel, $mail->recipient, $mail->subject, $mail->lead_id]);
        $this->assertStringContainsString('Please call Emma before 5pm', $mail->body);
        $this->assertStringContainsString("/leads/{$this->lead->uuid}/focus", $mail->body);

        $this->actingAs($this->mia)->get("/leads/{$this->lead->uuid}/focus")->assertOk()->assertSee('Note by Mona Member · told Mia Manager');
    }

    public function test_a_plain_note_tells_nobody_and_note_rules_are_unchanged(): void
    {
        $this->note(['body' => 'Just a note', 'mention' => ''])->assertSessionHas('status', 'Note saved.');
        $this->note(['body' => 'No field at all'])->assertSessionHas('status', 'Note saved.');
        $this->assertSame(0, OutboxMessage::count());
        $this->note(['body' => ''])->assertSessionHasErrors('body');
        $this->note(['body' => str_repeat('x', 1001)])->assertSessionHasErrors('body');
        $this->note(['body' => ['a']])->assertSessionHasErrors('body');
        $this->assertSame(2, $this->lead->events()->where('type', 'note')->count());
        User::factory()->viewer()->create();
        $this->note(['body' => 'x'], User::factory()->viewer()->create())->assertForbidden();
    }

    public function test_someone_who_cannot_be_told_means_nothing_is_saved(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $stranger = $this->inWorkspace($other, fn () => User::factory()->agent()->create(['name' => 'Stranger Danger']));
        $notMember = User::factory()->agent()->create(['name' => 'Loose User']);
        $notMember->memberships()->delete();

        foreach ([$this->mona->id => 'self', $stranger->id => 'other workspace', 999999 => 'unknown'] as $id => $why) {
            $this->note(['body' => 'Secret '.$why, 'mention' => $id])->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'not in this workspace'));
        }
        $this->note(['body' => 'x', 'mention' => 'abc'])->assertSessionHasErrors('mention');
        $this->note(['body' => 'x', 'mention' => [1, 2]])->assertSessionHasErrors('mention');
        $this->assertSame(0, $this->lead->events()->where('type', 'note')->count());
        $this->assertSame(0, OutboxMessage::count());
    }

    public function test_a_limited_teammate_who_cannot_open_the_lead_is_not_told(): void
    {
        $ben = User::factory()->agent()->create(['name' => 'Ben Agent', 'email' => 'ben@team.example']);
        $ownerBen = $this->owner('Ben Agent');
        $ownerBen->update(['user_id' => $ben->id]);
        $ownerMona = $this->owner('Mona Member');
        $ownerMona->update(['user_id' => $this->mona->id]);
        $this->lead->update(['owner_id' => $ownerMona->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();

        $this->assertFalse(Mentions::canOpen($this->lead, $ben), 'Ben only sees his own leads');
        $this->assertTrue(Mentions::canOpen($this->lead, $this->mia), 'a manager sees every lead');
        $this->assertTrue(Mentions::canOpen($this->lead, $this->mona), 'the owner sees it');

        $this->note(['body' => 'Ben, look at this', 'mention' => $ben->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'Ben Agent cannot open this lead'));
        $this->assertSame(0, $this->lead->events()->where('type', 'note')->count());
        $this->assertSame(0, OutboxMessage::count(), 'no email that would show the lead to someone who may not see it');

        $this->note(['body' => 'Mia, look at this', 'mention' => $this->mia->id])->assertSessionHas('status');
        $this->assertSame(1, OutboxMessage::count());
        $this->lead->update(['owner_id' => $ownerBen->id]);
        $this->actingAs($this->mia)->post("/leads/{$this->lead->uuid}/note", ['body' => 'Ben, yours now', 'mention' => $ben->id])->assertSessionHas('status', fn ($m) => str_contains($m, 'Ben Agent will be told'));
    }

    public function test_checking_someone_elses_view_never_changes_who_is_signed_in(): void
    {
        $this->actingAs($this->mona);
        $this->assertTrue(Mentions::canOpen($this->lead, $this->mia));
        $this->assertSame($this->mona->id, Auth::id());
        Auth::logout();
        Mentions::canOpen($this->lead, $this->mia);
        $this->assertNull(Auth::user(), 'nobody signed in stays nobody signed in');
    }

    public function test_the_lead_page_offers_the_other_members_and_hides_the_choice_when_alone(): void
    {
        $page = $this->actingAs($this->mona)->get("/leads/{$this->lead->uuid}/focus")->assertOk();
        $page->assertSee('Mia Manager')->assertSee('Nobody (just save)');
        $this->assertSame(0, substr_count($page->getContent(), '<option value="'.$this->mona->id.'"'), 'you cannot tell yourself');

        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get("/leads/{$this->lead->uuid}/focus")->assertOk()->assertDontSee('Nobody (just save)');

        $other = $this->makeWorkspace('Other customer');
        $this->actingAs($this->mona)->get("/leads/{$this->lead->uuid}/focus")->assertOk()->assertDontSee('Stranger');
    }
}
