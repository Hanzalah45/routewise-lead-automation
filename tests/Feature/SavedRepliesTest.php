<?php

namespace Tests\Feature;

use App\Mail\LeadEmail;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Message;
use App\Models\SavedReply;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Saved replies: shared wording that only fills the normal form. It never sends, never counts as contact, and never crosses workspaces. */
class SavedRepliesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->lead = $this->makeLead();
        Setting::put('messaging.brand', 'Bright Dental');
        Mail::fake();
    }

    private function makeLead(array $override = []): Lead
    {
        return Lead::create($override + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@bright.example',
            'email_normalized' => 'priya@bright.example', 'phone' => '+14155550123', 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(),
            'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function reply(array $o = []): SavedReply
    {
        return SavedReply::create($o + ['title' => 'Thanks, can we call?', 'channel' => 'any', 'subject' => 'Thanks for contacting {business}', 'body' => 'Hi {first_name}, this is {my_name} from {business}. When suits you for a quick call?']);
    }

    private function add(array $data = [], ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->member)->post('/settings/saved-replies', $data + ['title' => 'Quote follow-up', 'channel' => 'any', 'subject' => '', 'body' => 'Hi {first_name}, just checking you got our quote.']);
    }

    private function useIt(SavedReply|int $reply, string $channel = 'email', ?Lead $lead = null, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->member)->post('/leads/'.($lead ?? $this->lead)->uuid.'/saved-reply', ['channel' => $channel, 'saved_reply_id' => $reply instanceof SavedReply ? $reply->id : $reply]);
    }

    // ---- managing the list

    public function test_a_member_adds_edits_and_deletes_a_saved_reply_and_each_step_is_in_the_audit_log(): void
    {
        $this->add()->assertRedirect('/settings/saved-replies')->assertSessionHas('status');
        $r = SavedReply::firstOrFail();
        $this->assertSame('Quote follow-up', $r->title);
        $this->assertSame('Mona Member', $r->created_by);
        $this->assertNull($r->subject, 'an empty subject is stored as nothing');

        $this->actingAs($this->member)->get('/settings/saved-replies')->assertOk()->assertSee('Quote follow-up')->assertSee('1 of 100');
        $this->actingAs($this->member)->get("/settings/saved-replies/{$r->id}/edit")->assertOk()->assertSee('Save reply');

        $this->actingAs($this->member)->put("/settings/saved-replies/{$r->id}", ['title' => 'Quote chase', 'channel' => 'email', 'subject' => 'Your quote', 'body' => 'Hello {name}.'])->assertRedirect('/settings/saved-replies');
        $this->assertSame(['Quote chase', 'email', 'Your quote'], [$r->fresh()->title, $r->fresh()->channel, $r->fresh()->subject]);

        $this->actingAs($this->member)->delete("/settings/saved-replies/{$r->id}")->assertRedirect('/settings/saved-replies');
        $this->assertSame(0, SavedReply::count());
        $this->assertSame(['saved_reply.created', 'saved_reply.updated', 'saved_reply.deleted'], AuditLog::whereIn('action', ['saved_reply.created', 'saved_reply.updated', 'saved_reply.deleted'])->orderBy('id')->pluck('action')->all());
    }

    public function test_viewers_cannot_change_use_or_open_saved_replies(): void
    {
        $viewer = User::factory()->viewer()->create();
        $r = $this->reply();
        $this->add([], $viewer)->assertForbidden();
        $this->actingAs($viewer)->get('/settings/saved-replies')->assertForbidden();
        $this->actingAs($viewer)->put("/settings/saved-replies/{$r->id}", ['title' => 'x', 'channel' => 'any', 'body' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->delete("/settings/saved-replies/{$r->id}")->assertForbidden();
        $this->useIt($r, 'email', null, $viewer)->assertForbidden();
        $this->assertSame(1, SavedReply::count());
    }

    public function test_bad_input_is_refused_with_a_message_and_nothing_is_saved(): void
    {
        $this->add(['title' => '', 'body' => ''])->assertSessionHasErrors(['title', 'body']);
        $this->add(['title' => 'a'])->assertSessionHasErrors('title');
        $this->add(['body' => str_repeat('x', 1001)])->assertSessionHasErrors('body');
        $this->add(['title' => str_repeat('t', 61)])->assertSessionHasErrors('title');
        $this->add(['subject' => str_repeat('s', 151)])->assertSessionHasErrors('subject');
        $this->add(['channel' => 'sms'])->assertSessionHasErrors('channel');
        $this->add(['title' => ['array'], 'body' => ['array']])->assertSessionHasErrors(['title', 'body']);
        $this->add(['body' => 'Hi {firstname}, and {oops}'])->assertSessionHasErrors('body');
        $this->assertStringContainsString('{firstname}', session('errors')->first('body'));
        $this->assertStringContainsString('{first_name}', session('errors')->first('body'), 'the message names the fields that do work');
        $this->assertSame(0, SavedReply::count());
    }

    public function test_names_must_be_unique_ignoring_case_and_a_whatsapp_only_reply_keeps_no_subject(): void
    {
        $this->add(['title' => 'Quote Follow-up'])->assertSessionHasNoErrors();
        $this->add(['title' => '  quote follow-up '])->assertSessionHasErrors('title');
        $this->add(['title' => 'Chat hello', 'channel' => 'whatsapp', 'subject' => 'Ignored'])->assertSessionHasNoErrors();
        $this->assertNull(SavedReply::where('title', 'Chat hello')->value('subject'));
        $this->assertSame(2, SavedReply::count());

        $other = SavedReply::where('title', 'Chat hello')->first();   // saving a reply with its own name is fine
        $this->actingAs($this->member)->put("/settings/saved-replies/{$other->id}", ['title' => 'Chat hello', 'channel' => 'whatsapp', 'body' => 'New words'])->assertSessionHasNoErrors();
    }

    public function test_a_workspace_holds_at_most_one_hundred_and_says_so(): void
    {
        for ($i = 1; $i <= SavedReply::MAX_PER_WORKSPACE; $i++) {
            $this->reply(['title' => "Reply {$i}"]);
        }
        $this->add(['title' => 'One too many'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame(100, SavedReply::count());
        $this->actingAs($this->member)->get('/settings/saved-replies')->assertOk()->assertSee('reached the limit of 100');
    }

    public function test_html_in_a_reply_is_shown_as_text_not_run(): void
    {
        $this->reply(['title' => 'Tricky', 'body' => '<script>alert(1)</script> <b>bold</b> hello']);
        $page = $this->actingAs($this->member)->get('/settings/saved-replies')->assertOk();
        $page->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    // ---- using one on a lead

    public function test_using_a_reply_fills_the_form_with_the_names_in_place_and_sends_nothing(): void
    {
        $r = $this->reply();
        $this->useIt($r, 'email')->assertRedirect()->assertSessionHas('draft', fn ($d) => $d['channel'] === 'email'
            && $d['subject'] === 'Thanks for contacting Bright Dental'
            && $d['body'] === 'Hi Priya, this is Mona from Bright Dental. When suits you for a quick call?'
            && $d['is_ai'] === false && str_contains($d['label'], 'Thanks, can we call?'));

        Mail::assertNothingSent();
        $this->assertSame(0, Message::count(), 'choosing a reply stores no message');
        $fresh = $this->lead->fresh();
        $this->assertNull($fresh->first_response_at, 'choosing a reply is never first contact');
        $this->assertSame('pending', $fresh->sla_status);
    }

    public function test_a_lead_without_a_first_name_gets_there_and_whatsapp_gets_no_subject(): void
    {
        $lead = $this->makeLead(['first_name' => null, 'last_name' => null, 'email' => 'x@y.example', 'email_normalized' => 'x@y.example']);
        $r = $this->reply();
        $this->useIt($r, 'whatsapp', $lead)->assertSessionHas('draft', fn ($d) => $d['channel'] === 'whatsapp' && $d['subject'] === null && str_starts_with($d['body'], 'Hi there, this is Mona'));
    }

    public function test_a_reply_for_one_channel_is_not_offered_for_the_other(): void
    {
        $emailOnly = $this->reply(['title' => 'Email only', 'channel' => 'email']);
        $this->useIt($emailOnly, 'whatsapp')->assertRedirect()->assertSessionHas('error')->assertSessionMissing('draft');
        $this->useIt($emailOnly, 'email')->assertSessionHas('draft');

        $lead = $this->lead;
        $page = $this->actingAs($this->member)->get("/leads/{$lead->uuid}")->assertOk();
        $page->assertSee('Email only');
    }

    public function test_odd_input_when_using_a_reply_never_crashes(): void
    {
        $r = $this->reply();
        $url = "/leads/{$this->lead->uuid}/saved-reply";
        $this->actingAs($this->member)->post($url, [])->assertSessionHasErrors(['channel', 'saved_reply_id']);
        $this->actingAs($this->member)->post($url, ['channel' => 'sms', 'saved_reply_id' => $r->id])->assertSessionHasErrors('channel');
        $this->actingAs($this->member)->post($url, ['channel' => 'email', 'saved_reply_id' => 'abc'])->assertSessionHasErrors('saved_reply_id');
        $this->actingAs($this->member)->post($url, ['channel' => 'email', 'saved_reply_id' => [1, 2]])->assertSessionHasErrors('saved_reply_id');
        $this->actingAs($this->member)->post($url, ['channel' => ['email'], 'saved_reply_id' => $r->id])->assertSessionHasErrors('channel');
        $this->useIt(999999, 'email')->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, Message::count());
    }

    public function test_a_reply_deleted_after_the_page_was_opened_gives_a_clear_message_not_an_error_page(): void
    {
        $r = $this->reply();
        $id = $r->id;
        $r->delete();
        $this->useIt($id, 'email')->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'deleted'));
    }

    public function test_a_reply_that_grows_too_long_once_names_are_filled_in_is_refused_not_cut(): void
    {
        Setting::put('messaging.brand', str_repeat('B', 60));
        $r = $this->reply(['title' => 'Long', 'channel' => 'whatsapp', 'subject' => null, 'body' => str_repeat('x', 960).'{business}']);   // 970 saved, 1,020 after the name
        $this->useIt($r, 'whatsapp')->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'longer than the 1000'))->assertSessionMissing('draft');
    }

    public function test_the_lead_page_shows_the_picker_and_a_prompt_to_add_one_when_there_are_none(): void
    {
        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}")->assertOk()->assertSee('Add a saved reply');
        $this->reply();
        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}")->assertOk()->assertSee('Thanks, can we call?')->assertSee('Use it')->assertDontSee('Add a saved reply');
    }

    public function test_after_choosing_a_reply_the_text_is_in_the_email_form_ready_to_edit(): void
    {
        $r = $this->reply();
        $this->useIt($r, 'email');
        $page = $this->actingAs($this->member)->withSession(['draft' => ['channel' => 'email', 'subject' => 'Thanks for contacting Bright Dental', 'body' => 'Hi Priya, hello', 'label' => 'saved reply "x"', 'is_ai' => false, 'note' => null]])
            ->get("/leads/{$this->lead->uuid}")->assertOk();
        $page->assertSee('value="Thanks for contacting Bright Dental"', false)->assertSee('Hi Priya, hello')->assertSee('Nothing has been sent');
    }

    // ---- workspaces

    public function test_another_workspaces_replies_are_invisible_and_cannot_be_used_or_changed(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => SavedReply::create(['title' => 'Secret wording', 'channel' => 'any', 'body' => 'Private words']));
        $this->reply(['title' => 'Mine']);

        $this->actingAs($this->member)->get('/settings/saved-replies')->assertOk()->assertSee('Mine')->assertDontSee('Secret wording');
        $this->actingAs($this->member)->get("/settings/saved-replies/{$theirs->id}/edit")->assertNotFound();
        $this->actingAs($this->member)->put("/settings/saved-replies/{$theirs->id}", ['title' => 'Hijack', 'channel' => 'any', 'body' => 'x'])->assertNotFound();
        $this->actingAs($this->member)->delete("/settings/saved-replies/{$theirs->id}")->assertNotFound();
        $this->useIt($theirs, 'email')->assertRedirect()->assertSessionHas('error')->assertSessionMissing('draft');
        $this->inWorkspace($other, fn () => $this->assertSame('Secret wording', SavedReply::firstOrFail()->title));
    }

    public function test_the_same_name_can_exist_in_two_workspaces(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $this->inWorkspace($other, fn () => SavedReply::create(['title' => 'Quote follow-up', 'channel' => 'any', 'body' => 'Their words']));
        $this->add()->assertSessionHasNoErrors();
        $this->assertSame(1, SavedReply::count());
    }

    public function test_the_settings_hub_links_to_saved_replies(): void
    {
        $this->actingAs($this->member)->get('/settings')->assertOk()->assertSee('Saved replies');
    }
}
