<?php

namespace App\Site;

/**
 * schema.org JSON-LD for the public pages. Built in PHP rather than in Blade, because Blade reads "@context" as a directive.
 * Deliberately no ratings, reviews or prices: the site does not claim any.
 */
final class StructuredData
{
    public static function software(): string
    {
        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => config('app.name'),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'description' => 'Lead scoring, routing, first-response tracking and CRM sync.',
            'url' => url('/'),
            'publisher' => ['@type' => 'Organization', 'name' => config('site.company'), 'url' => url('/')],
        ]);
    }

    /** @param  array{title:string,summary:string}  $article */
    public static function article(array $article): string
    {
        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article['title'],
            'description' => $article['summary'],
            'author' => ['@type' => 'Organization', 'name' => config('site.company')],
            'mainEntityOfPage' => url()->current(),
        ]);
    }

    private static function encode(array $data): string
    {
        // JSON_HEX_TAG keeps "</script>" out of the output, whatever the content.
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    }
}
