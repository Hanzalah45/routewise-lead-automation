<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Mention;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Leads\Mentions;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** "@name" inside a note, and the in-app list of what teammates told you. */
class MentionsInboxTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $mona;
    private User $mia;
    private User $ben;
    private User $miaTwo;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mona = User::factory()->agent()->create(['name' => 'Mona Member', 'email' => 'mona@team.example']);
        $this->mia = User::factory()->manager()->create(['name' => 'Mia Manager', 'email' => 'mia@team.example']);
        $this->ben = User::factory()->agent()->create(['name' => 'Ben Baker', 'email' => 'ben@team.example']);
        $this->lead = $this->lead();
    }

    private function lead(array $o = []): Lead
    {
        $email = 'p'.Str::random(5).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function note(string $body, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->mona)->post("/leads/{$this->lead->uuid}/note", ['body' => $body] + $extra);
    }

    public function test_an_at_name_in_the_text_tells_that_person_by_email_and_in_the_app(): void
    {
        $this->note('@Mia can you call Emma today? cc @ben')->assertSessionHas('status', 'Note saved. Mia Manager and Ben Baker will all be told.');

        $this->assertEqualsCanonicalizing([$this->mia->id, $this->ben->id], Mention::pluck('user_id')->all());
        $this->assertEqualsCanonicalizing(['mia@team.example', 'ben@team.example'], OutboxMessage::where('kind', 'mention')->pluck('recipient')->all());
        $m = Mention::where('user_id', $this->mia->id)->firstOrFail();
        $this->assertSame(['Mona Member', $this->lead->id, null], [$m->by_name, $m->lead_id, $m->read_at]);
        $this->assertStringContainsString('can you call Emma today', $m->excerpt);
        $this->assertSame('Mia Manager, Ben Baker', $this->lead->events()->where('type', 'note')->firstOrFail()->meta['mention']);
    }

    public function test_the_dropdown_and_an_at_name_for_the_same_person_tell_them_once(): void
    {
        $this->note('@Mia please look', ['mention' => $this->mia->id])->assertSessionHas('status', 'Note saved. Mia Manager will be told.');
        $this->assertSame(1, Mention::count());
        $this->assertSame(1, OutboxMessage::where('kind', 'mention')->count());
    }

    public function test_only_names_that_can_be_matched_without_guessing_are_told(): void
    {
        $this->miaTwo = User::factory()->agent()->create(['name' => 'Mia Other', 'email' => 'mia2@team.example']);

        $this->note('@Mia which one of you?')->assertSessionHas('status', 'Note saved.');   // two Mias: nobody is guessed
        $this->assertSame(0, Mention::count());
        $this->note('@Mia Other and @Mia Manager please')->assertSessionHas('status', fn ($m) => str_contains($m, 'Mia Manager') && str_contains($m, 'Mia Other'));
        $this->assertSame(2, Mention::count());

        Mention::query()->delete();
        $this->note('email me at someone@ben.example, or @Mi, @Nobody, @ben', ['mention' => ''])->assertSessionHas('status', 'Note saved. Ben Baker will be told.');
        $this->assertSame([$this->ben->id], Mention::pluck('user_id')->all(), 'an @ inside an email address or a half name is not a mention');
        $this->note('@Mona Member talking to myself')->assertSessionHas('status', 'Note saved.');
        $this->assertSame(1, Mention::count(), 'you are never told about your own note');
    }

    public function test_someone_who_cannot_open_the_lead_is_named_but_not_told_and_the_note_is_still_saved(): void
    {
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();
        $owner = $this->owner('Mona Member');
        $owner->update(['user_id' => $this->mona->id]);
        $this->lead->update(['owner_id' => $owner->id]);

        $this->note('@Ben Baker please help')->assertSessionHas('status', fn ($m) => str_contains($m, 'Ben Baker cannot open this lead') && str_contains($m, 'not told'));
        $this->assertSame(0, Mention::count());
        $this->assertSame(0, OutboxMessage::where('kind', 'mention')->count());
        $this->assertTrue($this->lead->events()->where('type', 'note')->exists(), 'the note itself is kept');
    }

    public function test_the_mentions_list_is_private_marks_read_on_open_and_has_a_badge(): void
    {
        $this->note('@Mia look at this one');
        $other = $this->lead();
        $this->actingAs($this->mona)->post("/leads/{$other->uuid}/note", ['body' => '@Ben this too']);
        $miaItem = Mention::where('user_id', $this->mia->id)->firstOrFail();

        $page = $this->actingAs($this->mia)->get('/mentions')->assertOk();
        $page->assertSee('Mona Member mentioned you on Emma Anderson')->assertSee('look at this one')->assertSee('Mark all 1 as read')->assertDontSee('this too');
        $this->actingAs($this->mia)->get('/today')->assertSee('Teammates who asked you to look at a lead', false);

        $this->actingAs($this->ben)->get("/mentions/{$miaItem->id}/open")->assertNotFound();   // not someone else's
        $this->assertNull($miaItem->fresh()->read_at);
        $this->actingAs($this->mia)->get("/mentions/{$miaItem->id}/open")->assertRedirect("/leads/{$this->lead->uuid}/focus");
        $this->assertNotNull($miaItem->fresh()->read_at);
        $this->actingAs($this->mia)->get('/today')->assertDontSee('Teammates who asked you to look at a lead', false);
        $this->actingAs($this->mia)->get('/mentions')->assertOk()->assertDontSee('Mark all');
    }

    public function test_mark_all_read_only_touches_your_own(): void
    {
        $this->note('@Mia one');
        $this->note('@Mia two');
        $this->note('@Ben three');
        $this->actingAs($this->mia)->post('/mentions/read-all')->assertRedirect()->assertSessionHas('status', 'All marked as read.');
        $this->assertSame(0, Mention::where('user_id', $this->mia->id)->whereNull('read_at')->count());
        $this->assertSame(1, Mention::where('user_id', $this->ben->id)->whereNull('read_at')->count());
        $this->actingAs($this->mia)->post('/mentions/read-all')->assertSessionHas('status', 'Nothing was waiting.');
    }

    public function test_the_parser_ignores_text_without_an_at_sign_and_matches_whatever_the_case(): void
    {
        $this->assertSame([], Mentions::named('Mia Manager should call', $this->mona)->all());
        $this->assertSame([$this->mia->id], Mentions::named('please ask @MIA MANAGER, thanks', $this->mona)->pluck('id')->all());
        $this->assertSame([], Mentions::named('mail@mia.example', $this->mona)->all());
    }
}
