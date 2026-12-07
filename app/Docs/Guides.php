<?php

namespace App\Docs;

use Illuminate\Support\Str;

/**
 * The written guides of the API documentation. Each page is a Markdown file in resources/docs/. The files are ours (never
 * anything a person typed), so their HTML is shown as it is. {{base}}, {{site}} and {{app}} are filled in for this server.
 */
final class Guides
{
    /** group => [slug => [title, one line about it]], in the order of the menu */
    public const PAGES = [
        'Get started' => [
            'introduction' => ['Introduction', 'What you can do with the API, and where it lives.'],
            'quickstart' => ['Quickstart', 'Make a token and your first three requests.'],
            'authentication' => ['Authentication', 'API tokens, what they may do, and how to keep them safe.'],
            'changelog' => ['Changelog', 'What changed in the API.'],
        ],
        'Concepts' => [
            'errors' => ['Errors', 'One error shape everywhere, and what each code means.'],
            'rate-limits' => ['Rate limits', 'How many requests you may send, and what to do at the limit.'],
            'pagination' => ['Pagination', 'Reading long lists a page at a time.'],
            'accepted-values' => ['Finding accepted values', 'Where the ids and fixed words come from.'],
            'permissions' => ['Roles and permissions', 'Who may read and who may change.'],
            'conventions' => ['Ids, times and formats', 'The rules every request and answer follows.'],
        ],
        'Guides' => [
            'connect-your-tools' => ['Connect your own tools', 'Email, WhatsApp, Facebook, Slack, calls and AI, with your own accounts.'],
            'send-enquiries' => ['Send enquiries in', 'Signed webhooks for your server, n8n or Zapier.'],
            'work-with-leads' => ['Work a lead', 'From arrival to closed, through the API.'],
            'crm-records' => ['Contacts, companies and deals', 'Keep the built-in CRM in step with your systems.'],
            'not-covered' => ['What is not in the API', 'Things you do on the screens instead.'],
        ],
    ];

    public static function exists(string $slug): bool
    {
        return self::meta($slug) !== null;
    }

    /** @return array{title:string, summary:string, group:string}|null */
    public static function meta(string $slug): ?array
    {
        foreach (self::PAGES as $group => $pages) {
            if (isset($pages[$slug])) {
                return ['title' => $pages[$slug][0], 'summary' => $pages[$slug][1], 'group' => $group];
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_merge(...array_values(array_map('array_keys', self::PAGES)));
    }

    /** The page's Markdown with this server's addresses filled in: what "Copy page" gives. */
    public static function markdown(string $slug, string $site): string
    {
        $meta = self::meta($slug);
        $text = (string) file_get_contents(resource_path("docs/{$slug}.md"));

        return "# {$meta['title']}\n\n{$meta['summary']}\n\n".strtr(str_replace("\r\n", "\n", $text), [
            '{{base}}' => $site.'/api/v1', '{{site}}' => $site, '{{app}}' => (string) config('app.name'),
        ]);
    }

    /** @return array{html:string, toc:list<array{id:string,text:string,level:int}>} */
    public static function render(string $markdown): array
    {
        // The title and summary are drawn by the page itself.
        $body = preg_replace('/\A# [^\n]*\n\n[^\n]*\n\n/', '', $markdown);
        $html = Str::markdown($body, ['html_input' => 'allow']);
        $toc = [];
        $used = [];
        $html = preg_replace_callback('~<h([23])>(.*?)</h\1>~s', function (array $m) use (&$toc, &$used) {
            $text = html_entity_decode(strip_tags($m[2]), ENT_QUOTES);
            $id = Str::slug($text) ?: 'section';
            $used[$id] = ($used[$id] ?? 0) + 1;
            if ($used[$id] > 1) {
                $id .= '-'.$used[$id];
            }
            $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];

            return "<h{$m[1]} id=\"{$id}\">{$m[2]}</h{$m[1]}>";
        }, $html);
        $html = str_replace(['<table>', '</table>'], ['<div class="d-table"><table>', '</table></div>'], $html);

        return ['html' => $html, 'toc' => $toc];
    }

    /** @return array{0:?array{slug:string,title:string}, 1:?array{slug:string,title:string}} the page before and the page after */
    public static function neighbours(string $slug): array
    {
        $slugs = self::slugs();
        $at = array_search($slug, $slugs, true);
        $of = fn (?string $s) => $s ? ['slug' => $s, 'title' => self::meta($s)['title']] : null;

        return [$of($slugs[$at - 1] ?? null), $of($slugs[$at + 1] ?? null)];
    }
}
