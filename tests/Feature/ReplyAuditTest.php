<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Services\Leads\ReplyAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

class ReplyAuditTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function csv(string $body): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('leads.csv', $body);
    }

    private const FILE = "Name,Created,First reply,Value\n"
        ."Julia,2026-03-02 09:00,2026-03-02 09:03,1000\n"      // 3 min
        ."Liam,2026-03-02 10:00,2026-03-02 10:40,2000\n"     // 40 min
        ."Charlie,2026-03-02 11:00,2026-03-02 20:00,500\n"       // 9 h
        ."Dan,2026-03-02 12:00,2026-03-05 12:00,800\n"       // 3 days
        ."Amy,2026-03-02 13:00,,1,200\n"                      // never (value broken by the comma)
        ."Fay,2026-03-02 14:00,,300\n"                        // never, value 300
        ."Gus,not a date,2026-03-02 14:00,100\n"              // unreadable
        ."Anna,2026-03-02 15:00,2026-03-02 14:00,100\n";      // reply before arrival: unreadable

    public function test_the_report_counts_waits_never_replied_and_unreadable_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'audit');
        file_put_contents($path, self::FILE);
        $r = app(ReplyAudit::class)->run($path, ['received' => 'Created', 'replied' => 'First reply', 'name' => 'Name', 'value' => 'Value'], true);

        $this->assertSame(8, $r['total']);
        $this->assertSame(2, $r['unreadable']);
        $this->assertSame(6, $r['counted']);
        $this->assertSame(4, $r['replied']);
        $this->assertSame(2, $r['never']);
        $this->assertSame(['5 minutes' => 1, '1 hour' => 1, '1 day' => 1, 'later' => 1], $r['buckets']);
        $this->assertSame(3, $r['slow']);   // never twice, and one more than a day
        $this->assertSame(290, $r['median']);   // 3, 40, 540, 4320: the middle two (40 and 540) averaged
        unlink($path);
    }

    public function test_the_value_is_the_value_of_leads_that_waited_and_unreadable_values_are_counted_apart(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'audit');
        file_put_contents($path, "Created,First reply,Value\n2026-03-02 09:00,,\"1,500\"\n2026-03-02 09:00,2026-03-02 09:01,900\n2026-03-02 09:00,,n/a\n");
        $r = app(ReplyAudit::class)->run($path, ['received' => 'Created', 'replied' => 'First reply', 'name' => null, 'value' => 'Value'], true);

        $this->assertEquals(1500.0, $r['valueWaiting']);
        $this->assertSame(1, $r['waitingWithValue']);
        $this->assertSame(1, $r['waitingNoValue']);
        unlink($path);
    }

    public function test_day_first_and_month_first_dates_are_read_as_chosen(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'audit');
        file_put_contents($path, "Created,First reply\n03/04/2026 09:00,03/04/2026 09:10\n");
        $svc = app(ReplyAudit::class);

        $this->assertSame(10, $svc->run($path, ['received' => 'Created', 'replied' => 'First reply', 'name' => null, 'value' => null], true)['median']);
        $this->assertSame(10, $svc->run($path, ['received' => 'Created', 'replied' => 'First reply', 'name' => null, 'value' => null], false)['median']);
        file_put_contents($path, "Created,First reply\n31/12/2026 09:00,31/12/2026 09:05\n");
        $this->assertSame(0, $svc->run($path, ['received' => 'Created', 'replied' => 'First reply', 'name' => null, 'value' => null], false)['counted'], '31 as a month is not a date');
        $this->assertSame(1, $svc->run($path, ['received' => 'Created', 'replied' => 'First reply', 'name' => null, 'value' => null], true)['counted']);
        unlink($path);
    }

    public function test_columns_are_guessed_from_common_names(): void
    {
        $g = app(ReplyAudit::class)->guessColumns(['Full Name', 'Date received', 'First_Response', 'Deal value', 'Notes']);

        $this->assertSame(['received' => 'Date received', 'replied' => 'First_Response', 'name' => 'Full Name', 'value' => 'Deal value'], $g);
    }

    public function test_the_pages_work_end_to_end_and_nothing_becomes_a_lead(): void
    {
        Storage::fake('local');
        $user = User::factory()->owner()->create();

        $this->actingAs($user)->get('/leads/reply-check')->assertOk()->assertSee('How fast do you reply?');
        $go = $this->actingAs($user)->post('/leads/reply-check', ['file' => $this->csv(self::FILE)]);
        $go->assertRedirect();
        $page = $this->actingAs($user)->followingRedirects()->get($go->headers->get('Location'))->assertOk();

        $page->assertSee('Leads counted')->assertSee('Never replied')->assertSee('No reply, or the slowest replies')->assertSee('Dan')->assertSee('not lost revenue');
        $this->assertSame(0, Lead::count());
    }

    public function test_a_wrong_file_or_a_missing_column_is_explained_not_a_crash(): void
    {
        Storage::fake('local');
        $user = User::factory()->owner()->create();

        $this->actingAs($user)->post('/leads/reply-check', [])->assertSessionHasErrors('file');
        $this->actingAs($user)->post('/leads/reply-check', ['file' => $this->csv('')])->assertSessionHas('error');

        $go = $this->actingAs($user)->post('/leads/reply-check', ['file' => $this->csv("Foo,Bar\n1,2\n")]);
        $page = $this->actingAs($user)->followingRedirects()->get($go->headers->get('Location'))->assertOk();
        $page->assertSee('Choose the column that says when each lead arrived')->assertSee('Foo, Bar');

        $url = $go->headers->get('Location');
        $this->actingAs($user)->get($url.'?received=Foo')->assertOk()->assertSee('No row could be read');
        $this->actingAs($user)->get('/leads/reply-check/not-a-real-id')->assertNotFound();
        $this->actingAs($user)->get('/leads/reply-check/'.\Illuminate\Support\Str::uuid())->assertNotFound();
    }

    public function test_a_viewer_cannot_use_it_and_a_file_is_private_to_its_workspace(): void
    {
        Storage::fake('local');
        $user = User::factory()->owner()->create();
        $go = $this->actingAs($user)->post('/leads/reply-check', ['file' => $this->csv(self::FILE)]);
        $url = $go->headers->get('Location');

        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/leads/reply-check')->assertForbidden();
    }

    public function test_words_read_naturally(): void
    {
        $this->assertSame('no reply', ReplyAudit::words(null));
        $this->assertSame('under a minute', ReplyAudit::words(0));
        $this->assertSame('3 min', ReplyAudit::words(3));
        $this->assertSame('2 h 10 min', ReplyAudit::words(130));
        $this->assertSame('1 day', ReplyAudit::words(1440));
        $this->assertSame('4 days', ReplyAudit::words(5760));
    }
}
