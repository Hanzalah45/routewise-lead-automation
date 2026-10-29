# Routewise SEO: audit, keyword map, technical work and what is still manual

Written from the code and from measurements taken in this repository. **No search volumes, difficulty scores, rankings or competitor
data appear here, because none were available**: web search tools were not used for this work. Anything about demand or competition
below is a qualitative judgement and is labelled as one.

## 1. Audit of the existing site (before this work)

| Finding | Why it mattered |
|---|---|
| Canonical built from the request host | A platform's default domain next to the real domain would each become "canonical" |
| `robots.txt` listed app paths as `Disallow` | A blocked page cannot show a `noindex` header, and robots.txt is not protection; private pages had no noindex signal |
| No staging protection | A non-production copy could be indexed |
| `/pricing/` and `/pricing` both answered 200 | Duplicate URLs |
| No breadcrumb, Organization or WebSite data; articles had no dates | Weaker understanding of the site's structure |
| Unknown paths (404) carried no security or robots headers | Global middleware was attached only to the web and api groups |
| Page titles set with `@section('title', $value)` were escaped twice | A title such as `What "speed to lead" means` showed `&quot;` in the browser tab and in results |
| Icon font loaded for two icons | About 70 KB of CSS and a font file for nothing |

## 2. Keyword research, validated against the real product

What Routewise really does today: scores and routes inbound leads, runs a first-response deadline with escalation, saves leads into
its own early CRM (contacts, companies, a deals board, tasks, CSV, a pipeline report), and runs simple rule-based automations.
It does **not** offer a statistical forecast, "revenue intelligence", an AI sales assistant, or an AI-native CRM. The reading of
messages is rule-based; an optional AI provider exists but has not been run live.

The themes suggested in the brief, judged against that (qualitative; competition for the head terms is, in general, very high):

| Theme | Supported by the product? | Decision |
|---|---|---|
| Lead management software | Yes, it is the core | **Primary** for Home and Platform |
| Sales pipeline management software | Partly: a basic board, no forecasting models | Secondary, only on Platform (Built-in CRM). Not a primary target |
| CRM reporting and analytics | Modestly: one pipeline report | Informational article, not a landing page |
| CRM workflow automation / sales automation | Only simple rules inside the CRM | Mentioned in context. No dedicated page |
| Sales forecasting software | **No** (a weighted view of the user's own probabilities) | Not targeted. The informational article says plainly what the report cannot do |
| AI CRM, AI-powered CRM, AI sales assistant | **No** | Not targeted: it would misdescribe the product |
| Revenue operations, revenue intelligence | **No** | Not targeted |
| Customer relationship management platform, sales productivity software | Too broad / vague | Not targeted |

Terms that match what the product does, and are better bets for a small, honest product (all qualitative; none checked for volume):

- Speed to lead; lead response time; first response time for sales leads; response-time SLA.
- Lead routing software; round robin lead assignment; assigning leads by region or capacity; lead escalation.
- Lead scoring rules; lead scoring examples; lead qualification rules.
- Webhook lead capture; sending form leads to a CRM; signing webhooks.
- Pipeline report; weighted pipeline; win rate; stalled deals.

## 3. Keyword-to-page map (one main purpose per page)

| URL | Main search purpose | Notes |
|---|---|---|
| `/` | What Routewise is: lead response and routing with a built-in CRM | Brand and product explainer |
| `/platform` | How lead scoring, routing, the response clock and the built-in CRM work | Sections are anchored so other pages link to the exact part |
| `/solutions` | Who it is for: agencies, real estate and services, software sales, revenue leaders | Scenarios, not customer stories |
| `/integrations` | What it connects to and how mature each connection is | Signed webhooks, n8n, the built-in CRM, WhatsApp, with honest status |
| `/pricing` | Cost and trial terms | Limits read from `config/plans.php`; no invented prices |
| `/security` | Trust: what is and is not done | Branded and trust queries |
| `/resources` | Hub for guides | Five guides, nothing gated |
| `/resources/speed-to-lead` | "What is speed to lead, how do I measure it" | Informational |
| `/resources/lead-scoring-basics` | "How do I score leads without a data team" | Informational |
| `/resources/signing-webhooks` | "How do I sign webhooks" | Informational, developer audience |
| `/resources/lead-routing-methods` | "Round robin vs capacity vs region" | Informational |
| `/resources/pipeline-report-basics` | "How to read a pipeline report" | Informational |
| `/about`, `/contact`, legal pages | Brand, conversion, trust | Not search targets |

No near-duplicate pages exist or were created for keyword variants. Comparison and "alternatives" pages were deliberately not
written: they need verified facts about other products, which were not collected.

## 4. Technical SEO implemented

- **Indexing control:** only the marketing pages may be indexed. Every private page, error page and form post answers with
  `X-Robots-Tag: noindex, nofollow`, set by global middleware so even a 404 for an unknown path is covered. Private pages are
  protected by authentication, and robots.txt does not list them.
- **Staging safety:** only `APP_ENV=production` is indexable (override with `SITE_INDEXABLE`). Anywhere else: `noindex` header and
  meta tag, `Disallow: /` in robots.txt, no sitemap.
- **Canonical URLs:** configured host (`APP_URL`) plus the path, with no query string and no trailing slash. `/pricing/` gets one
  301 to `/pricing`; `/features` gets one 301 to `/platform`.
- **robots.txt and sitemap:** production robots allows crawling, blocks `/api/`, and names the sitemap. The sitemap lists each
  canonical page once on the configured host, with real `lastmod` dates for articles only.
- **Structured data (JSON-LD):** Organization and WebSite on Home, SoftwareApplication on Home, BreadcrumbList on every inner page,
  Article with real dates on guides. No ratings, reviews, offers or prices.
- **Metadata:** unique titles (about 60 characters or fewer) and descriptions (70 to 175 characters), Open Graph and Twitter card tags
  with a 1200 by 630 share image whose size is asserted, `og:type` article for guides, visible breadcrumbs.
- **Rendering:** all content is server-rendered HTML; JavaScript is used only for the menu, dropdown and form feedback.
- **Internal linking:** every page is reachable from Home by links (tested), each guide links on to the product section it
  describes, and no exact-match keyword anchors are repeated.
- **Language:** one language (English), so no hreflang. `lang="en"` is set.
- **Payload:** the icon font was removed (CSS 222 KB to 152 KB, 23 KB gzipped), product images are WebP with width, height, srcset
  and lazy loading below the first screen.

## 5. Measured performance (real, local, with limits)

Chrome, empty cache, the PHP development server on the same machine (no compression, no CDN, a single worker). Use these to compare
changes and spot heavy assets, **not** as production figures. INP needs real interaction and was not measured.

| Page | LCP desktop | LCP mobile (emulated) | CLS (worst) | Transfer (uncompressed) |
|---|---|---|---|---|
| `/` | 1.7 s | 1.3 s | 0.039 | 362 KB |
| `/platform` | 1.2 s | 1.6 s | 0.032 | 303 KB |
| `/pricing` | 1.3 s | 1.4 s | 0.049 | 259 KB |
| `/contact` | 1.0 s | 1.7 s | 0.009 | 258 KB |
| `/resources/speed-to-lead` | 0.9 s | 1.1 s | 0.037 | 256 KB |

All measured CLS values are under 0.1. The small shift comes from web fonts swapping in. Re-measure on the production host
(`npm`-free option: PageSpeed Insights, or Lighthouse in Chrome DevTools) once it is deployed behind compression.

Hosting caveat: on a free instance that sleeps when idle, the first request after a quiet period can take about a minute. A
crawler that hits that may time out. For a site that should rank, use an always-on instance.

## 6. Search Console and analytics: status

**Nothing was set up. No property was verified, no sitemap was submitted, and nothing is known to be indexed.** That needs your
domain and Google account. Exact steps:

1. Decide the canonical domain and set `APP_URL` to it (for example `https://www.example.com`), with `APP_ENV=production`.
2. In Google Search Console add a Domain property and verify it with the DNS TXT record Google shows (needs DNS access).
3. Submit `https://<your-domain>/sitemap.xml`.
4. Use URL Inspection on `/`, `/platform`, `/solutions`, `/integrations`, `/pricing`, `/security`, `/resources`, `/about`, `/contact`
   and request indexing for each.
5. Add the same site in Bing Webmaster Tools (it can import from Search Console).
6. Check the Pages report weekly for "Excluded by noindex" on public pages (should be none) and "Crawled, not indexed".

Measurement without tracking cookies: the site sets none, so no consent banner is needed. Conversions already exist in the database:
demo and contact requests are rows in `contact_requests` (with an `interest` column) and signups are new `users` and
`workspaces` rows, so counts by day need no extra script. If page-level analytics are wanted, use a cookieless, privacy-focused tool
(self-hosted or hosted), send only page URLs and two events (`signup_started`, `demo_requested`), and update the Cookies page first.
Never send form contents.

## 7. Content opportunities (not written yet)

- A tutorial on sending form leads into Routewise with n8n (the example workflows exist).
- "How to set a first-response deadline your team can keep" (partly covered in the speed-to-lead guide).
- Lead qualification questions to ask in a form.
- Each needs real examples and, where numbers are quoted, a source. Benchmarks about response times were not written because no
  verified source was collected.

## 8. Remaining work and known limits

| Item | State |
|---|---|
| Search Console, sitemap submission, analytics | Not done: needs your domain and accounts (section 6) |
| Production-host performance and field data | Not measured |
| Per-page share images | One shared image today |
| Legal entity name and address (Organization data and legal pages) | Missing, needs you |
| External links and mentions | None exist; ranking depends on them as much as on this work |
| Rankings | **Not promised.** Nothing here can guarantee a position |
