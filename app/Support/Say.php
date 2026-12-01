<?php

namespace App\Support;

use Stringable;

/**
 * A sentence the program writes into saved history (a lead's activity list). It is stored twice: as English text, which searches, exports and
 * tests rely on, and as its translation key with the values, so every person reads it in their own language.
 *
 *   $lead->record('note', Say::t(':name added the tag ":tag".', ['name' => $actor->name, 'tag' => $tag->name]));
 *   Say::t(':name closed this lead: :reason.', [...], words: ['reason'])      // 'words' are values that are themselves translatable words
 *   Say::t('...')->and($note ? Say::t('Note: :note', ['note' => $note]) : null)  // an optional second sentence, joined with a space
 */
final class Say implements Stringable
{
    /** @param list<array{0:string,1:array<string,scalar|null>,2:list<string>,3:string}> $parts key, values, translatable value names, text put before this part */
    private function __construct(private array $parts) {}

    /** @param array<string,scalar|null> $params @param list<string> $words names in $params whose value is a word to translate as well */
    public static function t(string $key, array $params = [], array $words = []): self
    {
        return new self([[$key, $params, $words, '']]);
    }

    /** Adds a following sentence (ignored when null). $glue goes between the two; a space unless the first one already ends the line. */
    public function and(?self $next, string $glue = ' '): self
    {
        if ($next === null) {
            return $this;
        }
        $parts = $this->parts;
        foreach ($next->parts as $i => $p) {
            $p[3] = $i === 0 ? $glue : $p[3];
            $parts[] = $p;
        }

        return new self($parts);
    }

    /** Runs $fn with the application language set to $locale (ignored when null or not offered) and puts the old one back. For text written once, for one reader. */
    public static function inLocale(?string $locale, callable $fn): mixed
    {
        $before = app()->getLocale();
        if ($locale !== null && Locales::isSupported($locale)) {
            app()->setLocale($locale);
        }
        try {
            return $fn();
        } finally {
            app()->setLocale($before);
        }
    }

    /** The language of the person with this email address (case-insensitive), or the application's own language when they have no account or no choice. */
    public static function localeForEmail(string $email): string
    {
        $locale = \App\Models\User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->value('locale');

        return Locales::isSupported($locale) ? $locale : (string) config('app.locale');
    }

    public function render(?string $locale = null): string
    {
        $out = '';
        foreach ($this->parts as [$key, $params, $words, $glue]) {
            foreach ($words as $name) {
                if (isset($params[$name])) {
                    $params[$name] = __((string) $params[$name], [], $locale);
                }
            }
            $out .= $glue.__($key, $params, $locale);
        }

        return $out;
    }

    public function __toString(): string
    {
        return $this->render('en');
    }

    /** @return list<array> */
    public function toArray(): array
    {
        return $this->parts;
    }

    public static function fromArray(array $parts): self
    {
        return new self($parts);
    }
}
