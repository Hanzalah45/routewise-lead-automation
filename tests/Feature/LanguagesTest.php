<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Locales;
use App\Support\WorkspaceTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpHizFlow;
use Tests\TestCase;

/** Seven languages: how a page picks one, that the choice sticks, that right-to-left pages get the right direction, and that the translation files are complete and safe. */
class LanguagesTest extends TestCase
{
    use RefreshDatabase, SetsUpHizFlow;

    private function source(): array
    {
        return json_decode((string) file_get_contents(base_path('lang/_source.json')), true);
    }

    private function translations(string $code): array
    {
        return json_decode((string) file_get_contents(base_path("lang/{$code}.json")), true);
    }

    /** @return list<string> every language except English, which is the text written in the views */
    private static function others(): array
    {
        return ['ur', 'ar', 'hi', 'es', 'de', 'fr'];
    }

    public static function codes(): array
    {
        return array_map(fn ($c) => [$c], self::others());
    }

    // ---- choosing the language

    public function test_the_default_is_english_left_to_right(): void
    {
        $this->get('/')->assertOk()->assertSee('<html lang="en" dir="ltr">', false)->assertHeader('Content-Language', 'en');
    }

    public function test_the_browser_language_is_used_when_we_offer_it_and_ignored_when_we_do_not(): void
    {
        $this->withHeaders(['Accept-Language' => 'de-DE,de;q=0.9,en;q=0.5'])->get('/')->assertSee('<html lang="de" dir="ltr">', false)->assertHeader('Content-Language', 'de');
        $this->withHeaders(['Accept-Language' => 'ar-AE,ar;q=0.9'])->get('/')->assertSee('<html lang="ar" dir="rtl">', false);
        $this->withHeaders(['Accept-Language' => 'ur-PK'])->get('/')->assertSee('<html lang="ur" dir="rtl">', false);
        $this->withHeaders(['Accept-Language' => 'ja-JP,ja;q=0.9,fr;q=0.4'])->get('/')->assertSee('<html lang="fr" dir="ltr">', false);   // the first one we offer, by weight
        $this->withHeaders(['Accept-Language' => 'ja-JP,zh;q=0.8'])->get('/')->assertSee('<html lang="en" dir="ltr">', false);
        foreach (['', '*', 'x', str_repeat('a,', 400), "de;q=abc", 'de;q=0'] as $odd) {
            $this->withHeaders(['Accept-Language' => $odd])->get('/')->assertOk();
        }
        $this->assertSame('es', Locales::fromHeader('fr;q=0.2, es;q=0.9, de;q=0.5'));
        $this->assertNull(Locales::fromHeader(null));
    }

    public function test_choosing_a_language_is_remembered_in_a_cookie_and_beats_the_browser(): void
    {
        $this->withHeader('Referer', 'http://localhost/pricing?x=1')->post('/locale', ['locale' => 'es'])->assertRedirect('/pricing?x=1')->assertCookie('hz_locale');
        $this->withCookie('hz_locale', 'fr')->withHeaders(['Accept-Language' => 'de'])->get('/')->assertSee('<html lang="fr"', false);
    }

    public function test_a_signed_in_persons_choice_is_kept_on_their_account_and_wins_over_the_cookie(): void
    {
        $user = User::factory()->agent()->create();
        $this->actingAs($user)->post('/locale', ['locale' => 'ur'])->assertRedirect();
        $this->assertSame('ur', $user->fresh()->locale);

        $this->actingAs(User::factory()->agent()->create(['locale' => 'bogus']))->get('/today')->assertOk()->assertSee('<html lang="en"', false);   // a value we do not offer is ignored
        $this->actingAs($user->fresh())->withCookie('hz_locale', 'de')->get('/today')->assertOk()->assertSee('<html lang="ur" dir="rtl">', false);
    }

    public function test_only_offered_languages_are_accepted_and_the_redirect_never_leaves_the_site(): void
    {
        foreach (['xx', '', 'EN', "en\nSet-Cookie: a=b", ['de']] as $bad) {
            $this->withHeader('Referer', 'http://localhost/pricing')->post('/locale', ['locale' => $bad])->assertRedirect()->assertSessionHas('error');
        }
        foreach (['https://evil.example/phish', 'http://localhost.evil.example/phish'] as $elsewhere) {
            $this->withHeader('Referer', $elsewhere)->post('/locale', ['locale' => 'de'])->assertRedirect('/');
        }
        // A path that browsers would read as another site ("//evil.example") is made an ordinary path on this one.
        $this->withHeader('Referer', 'http://localhost//evil.example/x')->post('/locale', ['locale' => 'de'])->assertRedirect('/evil.example/x');
    }

    // ---- the pages

    public function test_the_language_buttons_are_on_the_website_and_in_the_app(): void
    {
        $site = $this->get('/pricing')->assertOk()->getContent();
        foreach (config('locales.supported') as $code => $info) {
            $this->assertStringContainsString('name="locale" value="'.$code.'"', $site);
            $this->assertStringContainsString($info['name'], $site, 'each language is named in its own language');
        }
        $user = User::factory()->agent()->create();
        $this->actingAs($user)->get('/today')->assertOk()->assertSee('name="locale" value="ar"', false);
    }

    public function test_dates_follow_the_language(): void
    {
        $this->workspace->update(['timezone' => 'UTC']);
        $moment = Carbon::parse('2026-03-05 10:00:00', 'UTC');

        app()->setLocale('en');
        Carbon::setLocale('en');
        $this->assertStringContainsString('March', app(WorkspaceTime::class)->show($moment, 'j F Y'));
        Carbon::setLocale('de');
        $this->assertStringContainsString('März', app(WorkspaceTime::class)->show($moment, 'j F Y'));
        Carbon::setLocale('fr');
        $this->assertStringContainsString('mars', app(WorkspaceTime::class)->show($moment, 'j F Y'));
        Carbon::setLocale('en');
    }

    // ---- the translation files

    public function test_every_language_file_covers_exactly_the_same_strings(): void
    {
        $source = array_keys($this->source());
        $this->assertGreaterThan(400, count($source));
        foreach (self::others() as $code) {
            $this->assertFileExists(base_path("lang/{$code}.json"), $code);
            $t = $this->translations($code);
            $this->assertSame([], array_values(array_diff($source, array_keys($t))), "{$code}: strings with no translation");
            $this->assertSame([], array_values(array_diff(array_keys($t), $source)), "{$code}: translations of strings that do not exist");
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('codes')]
    public function test_translations_are_filled_in_safe_and_keep_what_must_not_change(string $code): void
    {
        $t = $this->translations($code);
        $same = 0;
        foreach ($this->source() as $en => $_) {
            $value = $t[$en] ?? '';
            $this->assertNotSame('', trim($value), "{$code}: empty translation of \"{$en}\"");
            $this->assertDoesNotMatchRegularExpression('/<[a-z\/][^>]*>|\{\{|\}\}|@php|<\?/i', $value, "{$code}: markup or template code in the translation of \"{$en}\"");
            // :placeholders, numbers and brand names survive
            preg_match_all('/:[a-z_]+/', $en, $a);
            preg_match_all('/:[a-z_]+/', $value, $b);
            $this->assertEqualsCanonicalizing($a[0], $b[0], "{$code}: placeholders changed in \"{$en}\"");
            foreach (['HizFlow', 'WhatsApp'] as $brand) {
                if (str_contains($en, $brand)) {
                    $this->assertStringContainsString($brand, $value, "{$code}: the name {$brand} must stay as written in \"{$en}\"");
                }
            }
            // Numbers stay, except where a language says them in words or in its own way: "9 pm" is "21:00" or "21 Uhr", "6 digits" is "الأرقام الستة".
            $localised = str_contains($en, ' pm') || str_contains($en, ' am') || str_starts_with($en, 'Open your authenticator app') || str_starts_with($en, 'Search leads, contacts, companies and deals');
            if (! $localised) {
                preg_match_all('/\d+/', $en, $n1);
                preg_match_all('/\d+/', $value, $n2);
                $this->assertEqualsCanonicalizing($n1[0], $n2[0], "{$code}: numbers changed in \"{$en}\"");
            }
            $same += $value === $en ? 1 : 0;
        }
        $this->assertLessThan(0.12 * count($this->source()), $same, "{$code}: too many strings are still the English text");
    }

    public function test_arabic_urdu_and_hindi_are_written_in_their_own_scripts(): void
    {
        foreach (['ar' => '/\p{Arabic}/u', 'ur' => '/\p{Arabic}/u', 'hi' => '/\p{Devanagari}/u'] as $code => $script) {
            $t = $this->translations($code);
            $inScript = count(array_filter($t, fn ($v) => preg_match($script, $v)));
            $this->assertGreaterThan(0.85 * count($t), $inScript, "{$code}: most strings should be in their own script");
        }
    }

    public function test_a_translated_page_shows_the_translation_and_an_untranslated_string_falls_back_to_english(): void
    {
        $de = $this->translations('de');
        $this->assertArrayHasKey('Forgot your password?', $de);

        $this->withHeaders(['Accept-Language' => 'de'])->get('/login')->assertOk()->assertSee($de['Forgot your password?'])->assertSee('<html lang="de"', false);
        $this->assertSame('A sentence nobody has translated', __('A sentence nobody has translated'));
        app()->setLocale('de');
        $this->assertSame('A sentence nobody has translated', __('A sentence nobody has translated'));
        app()->setLocale('en');
    }

    public function test_a_right_to_left_page_gets_the_right_to_left_rules_and_fonts(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $css = collect($manifest)->first(fn ($e) => str_ends_with($e['src'] ?? '', 'resources/css/site.scss'))['file'] ?? null;
        $this->assertNotNull($css);
        $text = str_replace(['"', "'", ' '], '', (string) file_get_contents(public_path('build/'.$css)));
        $this->assertStringContainsString("html[dir=rtl]", $text);
        $this->assertStringContainsString("html[lang=ar]", $text);
        $this->assertStringContainsString('.lang-switch', $text);
    }

    public function test_every_sentence_the_browser_script_builds_is_in_the_source_list(): void
    {
        $source = json_decode(file_get_contents(base_path('lang/_source.json')), true);

        foreach (\App\Support\JsStrings::KEYS as $key) {
            $this->assertArrayHasKey($key, $source, "Missing from lang/_source.json: {$key}");
        }
    }

    public function test_the_built_in_form_messages_exist_in_every_language(): void
    {
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');

        foreach (['ur', 'ar', 'hi', 'es', 'de', 'fr'] as $code) {
            $own = require base_path("lang/{$code}/validation.php");
            $this->assertSame(array_keys($english), array_keys($own), "{$code}: validation keys differ");
            $this->assertNotSame($english['required'], $own['required'], "{$code}: validation.required is still English");
            $this->assertStringContainsString(':attribute', $own['required'], "{$code}: validation.required lost its placeholder");
            $this->assertNotSame(trans('validation.required', ['attribute' => 'x'], 'en'), trans('validation.required', ['attribute' => 'x'], $code));
        }
    }

    // ---- Estonian is partly translated: the core screens, the rest falls back to English

    public function test_estonian_is_offered_and_every_translation_belongs_to_a_real_string_and_keeps_placeholders_and_numbers(): void
    {
        $this->assertTrue(\App\Support\Locales::isSupported('et'));
        $source = $this->source();
        $t = $this->translations('et');
        $this->assertGreaterThan(250, count($t));
        foreach ($t as $en => $value) {
            $this->assertArrayHasKey($en, $source, "et: translation of a string that does not exist: {$en}");
            $this->assertNotSame('', trim($value), "et: empty translation of \"{$en}\"");
            $this->assertDoesNotMatchRegularExpression('/<[a-z\/][^>]*>|\{\{|\}\}|@php|<\?/i', $value, "et: markup in \"{$en}\"");
            preg_match_all('/:[a-z_]+/', $en, $a);
            preg_match_all('/:[a-z_]+/', $value, $b);
            $this->assertEqualsCanonicalizing($a[0], $b[0], "et: placeholders changed in \"{$en}\"");
            foreach (['HizFlow', 'WhatsApp'] as $brand) {
                if (str_contains($en, $brand)) {
                    $this->assertStringContainsString($brand, $value);
                }
            }
        }
    }

    public function test_an_estonian_page_shows_estonian_and_falls_back_to_english_for_what_is_not_translated(): void
    {
        $user = User::factory()->agent()->create(['locale' => 'et']);
        $page = $this->actingAs($user)->get('/today')->assertOk()->assertHeader('Content-Language', 'et')->getContent();
        $this->assertStringContainsString('lang="et"', $page);
        $this->assertStringContainsString('Täna', $page);
        $this->assertSame('Untranslated sentence 123', __('Untranslated sentence 123'));
    }
}
