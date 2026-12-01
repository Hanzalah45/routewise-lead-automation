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
            'description' => 'Enquiry scoring, routing, first-response tracking and CRM sync.',
            'url' => Seo::baseUrl().'/',
            'publisher' => ['@type' => 'Organization', 'name' => config('site.company'), 'url' => Seo::baseUrl().'/'],
        ]);
    }

    /** Organization and WebSite for the home page. No search box and no ratings are claimed. */
    public static function organization(): string
    {
        $base = Seo::baseUrl();

        return self::encode(['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'Organization', '@id' => $base.'/#organization', 'name' => config('site.company'), 'url' => $base.'/', 'logo' => $base.'/brand/routewise-logo.png'],
            ['@type' => 'WebSite', '@id' => $base.'/#website', 'name' => config('app.name'), 'url' => $base.'/', 'publisher' => ['@id' => $base.'/#organization'], 'inLanguage' => 'en'],
        ]]);
    }

    /** @param  list<array{name:string,url:string}>  $trail */
    public static function breadcrumbs(array $trail): string
    {
        return self::encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn ($item, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $item['name'], 'item' => $item['url']], $trail, array_keys($trail),
        )]);
    }

    /** @param  array{title:string,summary:string,published?:string,modified?:string}  $article */
    public static function article(array $article): string
    {
        return self::encode(array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article['title'],
            'description' => $article['summary'],
            'datePublished' => $article['published'] ?? null,
            'dateModified' => $article['modified'] ?? ($article['published'] ?? null),
            'author' => ['@type' => 'Organization', 'name' => config('site.company')],
            'publisher' => ['@type' => 'Organization', 'name' => config('site.company'), 'logo' => ['@type' => 'ImageObject', 'url' => Seo::baseUrl().'/brand/routewise-logo.png']],
            'mainEntityOfPage' => Seo::baseUrl().'/resources/'.($article['slug'] ?? ''),
            'inLanguage' => 'en',
        ]));
    }

    private static function encode(array $data): string
    {
        // JSON_HEX_TAG keeps "</script>" out of the output, whatever the content.
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    }
}
