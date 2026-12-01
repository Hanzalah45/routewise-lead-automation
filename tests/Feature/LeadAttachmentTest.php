<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadAttachment;
use App\Models\LeadMerge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Files kept on a lead: safe to store, safe to download, gone with the lead's person. */
class LeadAttachmentTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private User $viewer;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->viewer = User::factory()->viewer()->create();
        $this->lead = $this->lead('Priya', 'priya@bright.example');
    }

    private function lead(string $first, string $email, array $o = []): Lead
    {
        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Nair', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
    }

    private function upload(UploadedFile $file, ?User $as = null, ?Lead $lead = null)
    {
        return $this->actingAs($as ?? $this->member)->post('/leads/'.($lead ?? $this->lead)->uuid.'/files', ['file' => $file]);
    }

    public function test_a_pdf_is_stored_privately_listed_and_written_to_the_history(): void
    {
        $this->upload(UploadedFile::fake()->create('Quote 2026.pdf', 120, 'application/pdf'))->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'Quote 2026.pdf'));

        $a = LeadAttachment::firstOrFail();
        $this->assertSame(['Quote 2026.pdf', 'Mona Member', $this->lead->id], [$a->name, $a->uploaded_by, $a->lead_id]);
        Storage::disk('local')->assertExists($a->path);
        $this->assertStringStartsWith("attachments/{$this->lead->workspace_id}/{$this->lead->id}/", $a->path);
        $this->assertStringNotContainsString('Quote', $a->path, 'stored under a random name');
        $this->assertTrue($this->lead->events()->where('type', 'attachment_added')->where('message', 'like', '%Mona Member added the file "Quote 2026.pdf"%')->exists());

        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}/focus")->assertOk()->assertSee('Quote 2026.pdf')->assertSee('Remove the file Quote 2026.pdf');
        $this->actingAs($this->viewer)->get("/leads/{$this->lead->uuid}/focus")->assertOk()->assertSee('Quote 2026.pdf')->assertDontSee('Remove the file');
    }

    public function test_only_documents_and_pictures_are_accepted_whatever_the_name_says(): void
    {
        foreach (['virus.exe', 'page.html', 'logo.svg', 'run.php', 'macro.docm', 'archive.zip', 'script.js'] as $bad) {
            $this->upload(UploadedFile::fake()->create($bad, 10))->assertSessionHasErrors('file');
        }
        $this->upload(UploadedFile::fake()->create('big.pdf', LeadAttachment::MAX_KB + 1, 'application/pdf'))->assertSessionHasErrors('file');
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/files", [])->assertSessionHasErrors('file');
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/files", ['file' => ['x']])->assertSessionHasErrors('file');
        $this->assertSame(0, LeadAttachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->upload(UploadedFile::fake()->image('Site visit.png'))->assertSessionHasNoErrors();
        $this->assertSame(1, LeadAttachment::count());
    }

    public function test_the_kind_of_file_is_decided_by_its_content_not_by_the_name_it_was_given(): void
    {
        // PHP code posing as a picture: it is judged by what it contains, so it is never stored or served as a .jpg or .php.
        $tmp = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($tmp, '<?php echo 1; ?> not a picture');
        $this->upload(new UploadedFile($tmp, 'photo.jpg', 'image/jpeg', null, true));

        $this->assertSame([], array_values(array_filter(Storage::disk('local')->allFiles(), fn ($f) => preg_match('/\.(jpe?g|php|phtml)$/i', $f))), 'nothing was saved under a picture or script extension');
        foreach (LeadAttachment::all() as $a) {
            $this->assertNotContains(pathinfo($a->path, PATHINFO_EXTENSION), ['jpg', 'jpeg', 'php', 'phtml'], 'saved as plain text at most');
            $this->assertStringEndsNotWith('.jpg', $a->name);
        }
    }

    public function test_a_name_with_folders_or_markup_is_cleaned(): void
    {
        $this->upload(UploadedFile::fake()->create('..\\..\\evil/<script>alert(1)</script>.pdf', 5, 'application/pdf'))->assertSessionHasNoErrors();
        $name = LeadAttachment::firstOrFail()->name;
        $this->assertStringEndsWith('.pdf', $name);
        $this->assertDoesNotMatchRegularExpression('#[<>/\\\\]#', $name);
    }

    public function test_a_download_is_always_a_file_to_save_and_needs_a_lead_the_person_may_open(): void
    {
        $this->upload(UploadedFile::fake()->create('notes.txt', 3, 'text/plain'));
        $a = LeadAttachment::firstOrFail();

        $r = $this->actingAs($this->viewer)->get("/leads/{$this->lead->uuid}/files/{$a->uuid}")->assertOk();
        $this->assertStringContainsString('attachment', $r->headers->get('content-disposition'));
        $this->assertSame('application/octet-stream', $r->headers->get('content-type'));
        $this->assertSame('nosniff', $r->headers->get('x-content-type-options'));
        $this->assertSame(1, AuditLog::where('action', 'lead.file_downloaded')->count());

        $other = $this->lead('Other', 'other@bright.example');
        $this->actingAs($this->member)->get("/leads/{$other->uuid}/files/{$a->uuid}")->assertNotFound();   // a file is only reachable through its own lead
        auth()->logout();
        $this->get("/leads/{$this->lead->uuid}/files/{$a->uuid}")->assertRedirect();   // signed out
    }

    public function test_remove_deletes_the_file_and_viewers_cannot_add_or_remove(): void
    {
        $this->upload(UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'));
        $a = LeadAttachment::firstOrFail();
        $this->upload(UploadedFile::fake()->create('b.pdf', 5, 'application/pdf'), $this->viewer)->assertForbidden();
        $this->actingAs($this->viewer)->delete("/leads/{$this->lead->uuid}/files/{$a->uuid}")->assertForbidden();
        $this->assertSame(1, LeadAttachment::count());

        $this->actingAs($this->member)->delete("/leads/{$this->lead->uuid}/files/{$a->uuid}")->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, LeadAttachment::count());
        Storage::disk('local')->assertMissing($a->path);
        $this->assertTrue($this->lead->events()->where('type', 'attachment_removed')->exists());
    }

    public function test_limits_per_lead_and_a_lead_whose_person_was_erased(): void
    {
        for ($i = 0; $i < LeadAttachment::MAX_PER_LEAD; $i++) {
            $this->upload(UploadedFile::fake()->create("f{$i}.txt", 1, 'text/plain'))->assertSessionHasNoErrors();
        }
        $this->upload(UploadedFile::fake()->create('one-more.txt', 1, 'text/plain'))->assertSessionHas('error', fn ($m) => str_contains($m, 'at most 20'));
        $this->assertSame(LeadAttachment::MAX_PER_LEAD, LeadAttachment::count());

        $erased = $this->lead('Gone', 'gone@bright.example', ['erased_at' => now()]);
        $this->upload(UploadedFile::fake()->create('x.txt', 1, 'text/plain'), null, $erased)->assertSessionHas('error', fn ($m) => str_contains($m, 'erased'));
    }

    public function test_files_follow_a_merge_and_come_back_on_undo(): void
    {
        $other = $this->lead('Priyanka', 'priyanka@other.example');
        $this->upload(UploadedFile::fake()->create('contract.pdf', 5, 'application/pdf'), null, $other);
        $file = LeadAttachment::firstOrFail();

        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/merge-another", ['other' => $other->uuid])->assertRedirect();
        $this->assertSame($this->lead->id, $file->fresh()->lead_id, 'the file moved to the lead that stayed');
        Storage::disk('local')->assertExists($file->path);

        $merge = LeadMerge::firstOrFail();
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/merges/{$merge->id}/undo")->assertRedirect();
        $this->assertSame($other->id, $file->fresh()->lead_id, 'and went home again');
    }

    public function test_a_privacy_erase_removes_the_files_of_that_person(): void
    {
        $this->upload(UploadedFile::fake()->create('passport-scan.pdf', 5, 'application/pdf'));
        $path = LeadAttachment::firstOrFail()->path;
        $keep = $this->lead('Keep', 'keep@bright.example');
        $this->upload(UploadedFile::fake()->create('keep.pdf', 5, 'application/pdf'), null, $keep);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/settings/privacy/erase', ['q' => 'priya@bright.example', 'confirm' => 'ERASE'])->assertRedirect();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame([$keep->id], LeadAttachment::pluck('lead_id')->all(), "someone else's file is untouched");
    }
}
