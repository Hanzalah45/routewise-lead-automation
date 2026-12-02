<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\Meeting;
use App\Models\Owner;
use App\Models\User;
use App\Models\WorkspaceUser;
use App\Services\Leads\Import\XlsxToCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;
use ZipArchive;

/** .xlsx import, "export selected", and what happens to a leaver's leads. */
class SmallGapsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function lead(string $first, ?Owner $owner = null, string $status = 'routed'): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Lead', 'email' => strtolower($first).'@x.example', 'email_normalized' => strtolower($first).'@x.example',
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => $status, 'owner_id' => $owner?->id, 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    /** A real, minimal .xlsx: shared strings, an inline string, a number, a boolean, a gap and a rich-text cell. */
    private function xlsx(array $parts = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', $parts['workbook'] ?? '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="Leads" sheetId="1" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/></sheets></workbook>');
        $zip->addFromString('xl/sharedStrings.xml', $parts['strings'] ?? '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="6" uniqueCount="6">'
            .'<si><t>name</t></si><si><t>email</t></si><si><t>phone</t></si><si><t>Emma Anderson</t></si><si><t>emma@bright.example</t></si><si><r><t>Tom </t></r><r><t>Becker, Jr.</t></r></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $parts['sheet'] ?? '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" t="s"><v>4</v></c><c r="C2"><v>4155550142</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>5</v></c><c r="C3" t="inlineStr"><is><t>+44 20 7123 4567</t></is></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    // ------------------------------------------------------------------ xlsx

    public function test_an_xlsx_sheet_becomes_a_csv_with_text_numbers_gaps_rich_text_and_inline_strings(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'c');
        $rows = app(XlsxToCsv::class)->convert($this->xlsx(), $csv);

        $this->assertSame(3, $rows);
        $parsed = array_map('str_getcsv', file($csv, FILE_IGNORE_NEW_LINES));
        $this->assertSame(['name', 'email', 'phone'], $parsed[0]);
        $this->assertSame(['Emma Anderson', 'emma@bright.example', '4155550142'], $parsed[1]);
        $this->assertSame(['Tom Becker, Jr.', '', '+44 20 7123 4567'], $parsed[2], 'a gap stays a gap, rich-text runs join, commas are quoted');
    }

    public function test_a_file_that_is_not_an_xlsx_or_is_unsafe_is_refused_with_a_plain_message(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'c');
        $notZip = tempnam(sys_get_temp_dir(), 'n');
        file_put_contents($notZip, 'just text');
        foreach ([[$notZip, 'not a valid Excel'], [$this->xlsx(['sheet' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "boom">]><worksheet><sheetData/></worksheet>']), 'not allowed']] as [$file, $message]) {
            try {
                app(XlsxToCsv::class)->convert($file, $csv);
                $this->fail('should have been refused');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_uploading_an_xlsx_goes_through_the_same_import_steps_and_the_excel_file_is_not_kept(): void
    {
        Storage::fake('local');
        $member = User::factory()->agent()->create();
        $file = new UploadedFile($this->xlsx(), 'leads.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($member)->post('/leads/import', ['file' => $file])->assertRedirect();
        $import = LeadImport::firstOrFail();
        $this->assertSame(2, $import->total_rows);
        $this->assertSame(['name', 'email', 'phone'], $import->headers);
        $this->assertTrue(Storage::disk('local')->exists($import->path));
        $this->assertStringEndsWith('.csv', $import->path);
        $this->assertSame([], array_filter(Storage::disk('local')->allFiles(), fn ($f) => str_ends_with($f, '.xlsx')));

        $bad = new UploadedFile($this->xlsx(['sheet' => '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>']), 'empty.xlsx', null, null, true);
        $this->actingAs($member)->post('/leads/import', ['file' => $bad])->assertSessionHas('error');
        $this->assertSame(1, LeadImport::count(), 'an empty workbook starts nothing');
    }

    // ------------------------------------------------------------------ export selected

    public function test_export_selected_returns_only_the_ticked_leads_the_person_may_read(): void
    {
        $a = $this->lead('Alpha');
        $b = $this->lead('Bravo');
        $c = $this->lead('Charlie');
        $manager = User::factory()->manager()->create();

        $csv = $this->actingAs($manager)->get('/leads/export?'.http_build_query(['ids' => [$a->uuid, $c->uuid, 'not-a-uuid', (string) Str::uuid()]]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Alpha Lead', $csv);
        $this->assertStringContainsString('Charlie Lead', $csv);
        $this->assertStringNotContainsString('Bravo Lead', $csv);
        $this->assertSame(2, AuditLog::where('action', 'leads.exported')->latest('id')->first()->meta['rows']);

        $none = $this->actingAs($manager)->get('/leads/export?ids[]=nope')->assertOk()->streamedContent();
        $this->assertSame(1, count(array_filter(explode("\n", trim($none)))), 'a selection of nothing exports only the header');
        $this->actingAs(User::factory()->agent()->create())->get('/leads/export?ids[]='.$a->uuid)->assertForbidden();
    }

    public function test_the_list_offers_checkboxes_to_people_who_may_export_and_not_to_others(): void
    {
        $this->lead('Alpha');
        $this->actingAs(User::factory()->manager()->create())->get('/leads/list')->assertSee('name="ids[]"', false)->assertSee('Export selected');
        // A member cannot export, so no export button; they may give leads to someone while the workspace allows it, which needs the same ticks.
        $member = User::factory()->agent()->create();
        $this->actingAs($member)->get('/leads/list')->assertSee('name="ids[]"', false)->assertDontSee('Export selected')->assertSee('Give selected to someone');
        \App\Models\Setting::put(\App\Support\RecordVisibility::REASSIGN_KEY, '0');
        app(\App\Support\RecordVisibility::class)->flush();
        // The ticks are still there because they can close leads; only the export and hand-over buttons are gone.
        $this->actingAs($member)->get('/leads/list')->assertSee('name="ids[]"', false)->assertSee('Close selected')->assertDontSee('Export selected')->assertDontSee('Give selected to someone');
        // A viewer can do none of the three, so nothing to tick.
        $this->actingAs(User::factory()->viewer()->create())->get('/leads/list')->assertDontSee('name="ids[]"', false)->assertDontSee('Close selected');
    }

    // ------------------------------------------------------------------ leaving

    public function test_removing_a_member_pauses_their_owner_profile_and_leaves_their_leads_for_a_manager_to_hand_over(): void
    {
        $leaver = User::factory()->agent()->create(['name' => 'Leah Leaver']);
        $profile = $this->owner('Leah Leaver');
        $profile->update(['user_id' => $leaver->id]);
        $this->lead('One', $profile);
        $this->lead('Two', $profile);
        $this->lead('Junk', $profile, 'spam');
        $membership = WorkspaceUser::where('user_id', $leaver->id)->where('workspace_id', $this->workspace->id)->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete("/team/members/{$membership->id}")->assertRedirect();
        $profile->refresh();
        $this->assertSame([false, null], [(bool) $profile->active, $profile->user_id]);
        $this->assertSame(2, Lead::where('owner_id', $profile->id)->whereNotIn('status', ['spam', 'duplicate'])->count(), 'nothing moved by itself');
        $this->assertSame(2, AuditLog::where('action', 'owner.paused_on_removal')->firstOrFail()->meta['leads_waiting']);

        $this->actingAs(User::factory()->manager()->create())->get('/owners')->assertSee('is paused and still has')->assertSee('Hand over');
    }

    public function test_a_manager_hands_a_paused_owner_s_leads_over_with_history_and_the_rules_hold(): void
    {
        $from = $this->owner('Leah Leaver');
        $from->update(['active' => false]);
        $to = $this->owner('Sam Turner');
        $lead = $this->lead('One', $from);
        $meeting = Meeting::create(['lead_id' => $lead->id, 'owner_id' => $from->id, 'title' => 'Demo', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
        $manager = User::factory()->manager()->create(['name' => 'Mia Manager']);

        $this->actingAs(User::factory()->agent()->create())->post("/owners/{$from->id}/handover", ['to' => $to->id])->assertForbidden();
        $this->actingAs($manager)->post("/owners/{$from->id}/handover", ['to' => '999999'])->assertSessionHas('error');
        $paused = $this->owner('Paused Pat');
        $paused->update(['active' => false]);
        $this->actingAs($manager)->post("/owners/{$from->id}/handover", ['to' => $paused->id])->assertSessionHas('error');
        $this->assertSame($from->id, $lead->refresh()->owner_id);

        $this->actingAs($manager)->post("/owners/{$from->id}/handover", ['to' => $to->id])->assertSessionHas('status');
        $this->assertSame($to->id, $lead->refresh()->owner_id);
        $this->assertSame($to->id, $meeting->refresh()->owner_id);
        $this->assertStringContainsString('Handover from Leah Leaver', $lead->events()->where('type', 'reassigned')->latest('id')->firstOrFail()->message);
        $this->assertSame(1, AuditLog::where('action', 'owner.handed_over')->count());

        $this->actingAs($manager)->get('/owners')->assertDontSee('is paused and still has');
    }

    public function test_handing_over_to_unassigned_is_allowed_and_to_the_same_owner_is_not(): void
    {
        $from = $this->owner('Leah Leaver');
        $lead = $this->lead('One', $from);
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->post("/owners/{$from->id}/handover", ['to' => $from->id])->assertSessionHas('error');
        $this->actingAs($manager)->post("/owners/{$from->id}/handover", ['to' => 'none'])->assertSessionHas('status');
        $this->assertNull($lead->refresh()->owner_id);
    }
}
