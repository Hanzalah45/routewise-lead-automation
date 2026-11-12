<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Services\Leads\ReplyAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeLeadFile;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The reply-speed check against believable made-up businesses whose true answers are known in advance. */
class ReplyAuditRealisticDataTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const COLS = ['received' => 'Created', 'replied' => 'First reply', 'name' => 'Name', 'value' => 'Value'];

    private function audit(string $csv, bool $dayFirst = true): array
    {
        $path = tempnam(sys_get_temp_dir(), 'fake');
        file_put_contents($path, $csv);
        try {
            return app(ReplyAudit::class)->run($path, self::COLS, $dayFirst);
        } finally {
            unlink($path);
        }
    }

    private function assertMatchesTruth(array $truth, array $r, string $label): void
    {
        foreach (['total', 'counted', 'unreadable', 'replied', 'never', 'median', 'slow', 'waitingWithValue', 'waitingNoValue'] as $k) {
            $this->assertSame($truth[$k], $r[$k], "{$label}: {$k}");
        }
        $this->assertSame($truth['buckets'], $r['buckets'], "{$label}: buckets");
        $this->assertEqualsWithDelta($truth['valueWaiting'], $r['valueWaiting'], 0.001, "{$label}: value");
    }

    public static function businesses(): array
    {
        $out = [];
        foreach (array_keys(FakeLeadFile::PROFILES) as $profile) {
            foreach (['iso' => true, 'dmy' => true, 'words' => true] as $style => $dayFirst) {
                foreach ([',', ';'] as $delimiter) {
                    $out["{$profile} / {$style} / ".($delimiter === ',' ? 'comma' : 'semicolon')] = [$profile, $style, $delimiter];
                }
            }
        }

        return $out;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('businesses')]
    public function test_the_numbers_match_the_truth_for_every_kind_of_business_and_file_style(string $profile, string $style, string $delimiter): void
    {
        foreach ([1, 2] as $seed) {
            $file = FakeLeadFile::make($profile, 400, $seed, $style, $delimiter);

            $this->assertMatchesTruth($file['truth'], $this->audit($file['csv']), "{$profile}/{$style}/seed {$seed}");
        }
    }

    public function test_a_clean_file_has_no_unreadable_rows_and_a_slow_business_looks_slower_than_a_fast_one(): void
    {
        $fast = FakeLeadFile::make('clinic', 600, 7, 'iso', ',', false);
        $slow = FakeLeadFile::make('home_services', 600, 7, 'iso', ',', false);
        $a = $this->audit($fast['csv']);
        $b = $this->audit($slow['csv']);

        $this->assertSame(0, $a['unreadable']);
        $this->assertSame(0, $b['unreadable']);
        $this->assertGreaterThan($a['slow'], $b['slow'], 'the home-services business leaves more leads waiting');
        $this->assertGreaterThan($a['median'], $b['median']);
    }

    public function test_a_file_over_the_row_limit_says_so_instead_of_cutting_it_silently(): void
    {
        $file = FakeLeadFile::make('agency', ReplyAudit::MAX_ROWS + 40, 3, 'iso', ',', false);
        $r = $this->audit($file['csv']);

        $this->assertTrue($r['truncated']);
        $this->assertSame(ReplyAudit::MAX_ROWS, $r['total']);
        $this->assertFalse($this->audit(FakeLeadFile::make('agency', 50, 3)['csv'])['truncated']);
    }

    public function test_through_the_website_a_file_with_a_byte_order_mark_and_semicolons_gives_the_same_answer_and_creates_no_leads(): void
    {
        Storage::fake('local');
        $this->seedScoring();
        $user = User::factory()->owner()->create();
        $file = FakeLeadFile::make('clinic', 250, 11, 'dmy', ';');
        $upload = UploadedFile::fake()->createWithContent('clinic-march.csv', "\xEF\xBB\xBF".$file['csv']);

        $go = $this->actingAs($user)->post('/leads/reply-check', ['file' => $upload]);
        $page = $this->actingAs($user)->followingRedirects()->get($go->headers->get('Location'))->assertOk();

        $page->assertSee(number_format($file['truth']['counted']))->assertSee('Never replied');
        $this->assertStringContainsString('<option value="Created" selected', preg_replace('/\s+/', ' ', $page->getContent()), 'the date columns were found by themselves');
        $this->assertSame(0, Lead::count());
    }

    public function test_the_same_file_can_be_checked_in_month_first_style_without_a_crash(): void
    {
        $file = FakeLeadFile::make('clinic', 200, 5, 'dmy', ',');
        $r = $this->audit($file['csv'], false);

        // Day-first dates like 25/03 are not valid month-first dates, so many rows are skipped, but the page still answers.
        $this->assertGreaterThan(0, $r['unreadable']);
        $this->assertSame(200, $r['total']);
    }
}
