# Home page: final section list, voice and the portal tour (17 Nov 2026)

Decided from the section count of 33 CRM home pages (`WEBSITE-RESEARCH.md`), ChatGPT and Gemini (Grok could not be reached this round), and the real feature list of the product.

## Sections, in order, and why each is there

| # | Section | Job | Checked against the 33 pages |
|---|---|---|---|
| 1 | Hero with a live demo, two buttons, a "Watch the portal tour" link | Say what it is, show it working, give the first step | Hero 33 of 33 |
| 1b | "Enquiries arrive from" strip | "It fits how my enquiries arrive"; stands in for a logo strip | Trust strip about 25 of 33; integrations about 13 |
| 2 | The problem | Make the cost of a missed enquiry visible | Value statement about 8 |
| 3 | An owner for every enquiry | Show assignment with the reason | Feature block |
| 4 | The response clock | Show the deadline, the miss and the next person | Feature block |
| 5 | The portal tour: 13 tools in six jobs, each a jump point in the video | Answer "how many features, how do they work, how is it used" | Product demo video; replaces the missing customer proof |
| 6 | One complete history | The lead record, large | Feature block |
| 7 | The owner's view | Reports for the owner | Feature block |
| 8 | The pipeline | The deals board, large | Feature block |
| 9 | Your kind of business (four tabs) | "This is for me" | By industry about 11 |
| 10 | Team and privacy | Roles, audit log, consent, export, erasure | Security about 6 |
| 11 | Questions | Last doubts | FAQ about 5 |
| 12 | Closing call to action | One action | Final call to action about 30 |

Left out on purpose: customer logos, ratings, customer stories, pricing teaser (nothing real to show), a separate AI block (message reading is rule-based, with an optional AI), developer API and changelog (not for a clinic owner).

## The 13 tools in six jobs

1. **Capture**: lead sources (forms, lead ads, WhatsApp, imports), duplicate and spam handling, consent.
2. **Understand**: scoring rules and a simulator; reading the message for intent, urgency, budget and timing.
3. **Assign and time**: routing by region, segment and daily capacity; the response clock with escalation and alerts.
4. **Talk and book**: inbox and replies, follow-ups and meetings, calls.
5. **Track**: contacts and deals, pipeline report, automations.
6. **Team and privacy**: roles and audit log, privacy tools.

## Voice rules used in the copy

- Sentence case everywhere. Present tense for what the product does.
- Short sentences, mostly under 16 words. One idea each.
- Plain words an owner uses: enquiry, owner, reply, deadline, appointment, deal. No software jargon in headlines.
- No trailing full stops on headings or labels; two-tone headings (dark first part, grey second part).
- Numbers are digits. Nothing is invented: figures on the page come from the demo data, and the page makes no claim about results.
- Buttons start with a verb: Start, Book, Watch, See.
- Banned: revolutionise, seamless, cutting-edge, unleash, supercharge, game-changing, effortless, next-generation, AI-powered.

## The portal tour video

`public/videos/portal-tour.mp4`, 101 seconds, 1440 x 810, 4.6 MB, silent, captions on every scene. Twelve real portal screens (demo data) plus one team-and-privacy scene, an intro and a closing. Source: `marketing-video/src/Tour.tsx`. The six-job index on the home page jumps to the matching scene (0:04, 0:12, 0:27, 0:50, 1:29). It shows the lead sources, leads list, scoring rules, lead record, response deadline settings, duplicates, deals board, contacts, automations, pipeline report, source report and dashboard.

Not yet on screen in the video (the portal has them, a recording of each is still to be made): the inbox, follow-ups and meetings, the booking page, calls, and the team pages. They are described in text on those scenes.

Seeking inside the video needs a web server that answers byte-range requests (Apache, nginx, any real host). PHP's built-in `artisan serve` does not, so in local development the jump buttons start from the beginning.

## Pricing, customer logos and customer quotes (added 17 Nov)

- **Pricing** is on the home page and the pricing page: the 14-day free trial and the founding pilot (USD 49 a month per workspace, 60 days, up to 5 people, setup help, weekly check-in, provider charges separate, terms shown before payment). The figures come from the owner's go-to-market plan and live in `config/site.php` (`pilot`); `SITE_PILOT_PRICE` changes the price line and `SITE_PILOT_ENABLED=false` removes the pilot.
- **Customer logos and quotes** have their own sections, and they appear by themselves when `config/site.php` has real entries in `customer_logos` and `testimonials` (a quote needs `'approved' => true`). Both lists are empty now. They must never hold a company or a person that has not agreed in writing, and no one writes a quote for a customer. A test checks that nothing shows while the lists are empty and that an unapproved quote never shows.

## Research strip under the problem section

Two figures from one published study, with the source and its limits on the page: Oldroyd, McElheran and Elkington, "The Short Life of Online Sales Leads", Harvard Business Review, March 2011 (nearly seven times as likely to reach a decision maker when contacted within an hour; 23% of 2,241 audited companies never replied; average reply 42 hours). The figures were suggested by ChatGPT and match what the study is widely reported to say; HBR's page is paywalled, so only the title, authors and date were confirmed from the page itself. Check the numbers against the article before the site goes public. Avoided on purpose: "21x within five minutes" (vendor data, 2007), "78% buy from the first responder" and "391% more conversions" (no reliable source).
