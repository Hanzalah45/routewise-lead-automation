# Pilot launch checklist

Purpose: everything that must be true before the first paying pilot business is let in.
Split in two: what the software already proves (checked by Claude, repeatable), and what only the owner can do (accounts, money, law, people).
Nothing here is sent, published or paid for by Claude. Drafts for the pilot offer and onboarding are in `docs/PILOT-OFFER.md`; the weekly scorecard is in `docs/PILOT-METRICS.md`.

## Part 1. Verified in the software (13 Nov 2026)

| Check | Result |
|---|---|
| Full test suite | 1252 of 1252 pass |
| Production boot (`php artisan optimize`: config, routes, views, events cached) | passes (re-run after the last feature) |
| Dependency security audit (`composer audit`) | **no advisories** (re-run after the last feature) |
| Real email through the test sender (Resend) | reaches the owner's own address; to other addresses it is refused until a sending domain is verified (item 3) |
| Public pages (booking page, customer cancel link, calendar feed) | no sign-in leaks, signed or secret links only, rate limited, outside addresses guarded against internal-network access |
| Four pilot-gate modules (lead capture + health, Monday report, message logging, next steps + chase) | built, tested, and walked through in a browser at phone, tablet, desktop, dark mode and right-to-left |
| Honest-state rule | "contacted" is only set by a person; automatic replies never count; failed sends show red |
| Never-silent rule | broken lead source raises a banner and an admin email; lists show a notice instead of cutting rows |

### Part 1b. What is built (owner rule: everything decided is built before the pilot opens)

| Feature | State | Needs from the owner |
|---|---|---|
| Lead capture, reply timers, Monday report, next steps and chase | built, tested | nothing |
| WhatsApp / email logging, saved replies, tags, saved views, search, @mentions, my alerts | built, tested | nothing |
| Trash and undo, privacy requests (export and erase), custom fields, bulk hand-over, duplicate merge | built, tested | nothing |
| Ask for a review | built, tested | each business pastes its own Google review link |
| Booking page, customer reminders, no-show recovery | built, tested | working email (item 3); each business sets its hours |
| My calendar (read-only feed) and installable phone app | built, tested; service worker checked in Node only | try the install on a real phone once the site is on https |
| Your other tools (HubSpot, Pipedrive, web address / Google Sheet) | built, tested with faked answers | **one live test per vendor** with a real client account (see "Before the pilot" below) |
| Two-way SMS and a real phone line, missed-call text-back | **not built** | a phone provider account (for example Twilio) and, for USA numbers, carrier registration. Decide whether the pilot waits for it or starts without it. |
| Open decisions: website chat widget, email open tracking, an AI that answers customers, a free tier | not built | your decision for each |

Run again before every release: `composer audit`, `php artisan test`, `php artisan optimize` then `php artisan optimize:clear` (on a dev machine).

Known local-only warnings from `php artisan routewise:health` (these disappear on a real server once Part 2 is done): no scheduler heartbeat, low disk space on the dev laptop, no backup passphrase, mail only written to the log.

## Part 2. Only the owner can do these

Order matters: items 1 to 6 are required before any pilot business signs in. Items 7 to 12 can follow in the first week.

### Required before the first pilot

1. **A server and a web address with HTTPS.**
   Any small Linux server or the existing Docker setup (`Dockerfile`, `render.yaml`). Point a domain at it, turn on HTTPS, set `APP_ENV=production`, `APP_DEBUG=false`, a fresh `APP_KEY`, and `APP_URL` to the real address. Use a real database (MySQL or Postgres), not the dev SQLite file.
   Why only you: it needs your payment method and your domain registrar.
2. **A product name you are willing to keep.**
   See docs/NAME-SHORTLIST.md (eight names checked on 13 Nov 2026, recommendation InquiryBell). "Routewise" is only a working title: the US trademark search found a conflict, so do not print it on invoices, the sign-up page or outreach. Choose the final name, check the USA, UK and UAE registers and the .com and social handles, and only then buy the domain. The code uses the name in screens and emails, so after the choice it is one rename pass, done before any customer sees it.
3. **An email sending service** (Resend, Postmark, Amazon SES or your own SMTP).
   Set `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`. Verify your sending domain (SPF and DKIM) with the provider. **Replace the test key:** the key that was used for testing sits in the developer's local `.env` and in a chat; delete it in the provider's dashboard and create a new one for production. The booking confirmations and reminders to customers also depend on this. Without it, new-lead alerts, the Monday report and next-step reminders are only written to a log and nobody receives them. This is the single most important item: the product's promise is that a person is told.
4. **A real manager and operator email.**
   `ROUTEWISE_MANAGER_EMAIL` (who is told when something escalates and no one owns it) and `ROUTEWISE_ALERT_EMAIL` (you, the operator: health alerts).
5. **The two background jobs running all the time.**
   A cron entry `* * * * * php /path/artisan schedule:run` (or `php artisan schedule:work` under a process manager) and a queue worker (`php artisan queue:work`). Without the scheduler no deadline is checked, no Monday report is sent, no reminder goes out. After starting, `php artisan routewise:health` must say the scheduler is alive.
6. **Backups that leave the machine.**
   Set `ROUTEWISE_BACKUP_PASSPHRASE` (16 or more characters, kept in a password manager, not in the repository) and `ROUTEWISE_BACKUP_KEEP`. Copy the encrypted files to a second place every night (another provider or storage bucket). Run one restore drill on the production machine (`docs/OPERATIONS.md`) and write down the date. Customer data is the product; losing it ends the pilot.

### In the first week

7. **Uptime monitor.** Set `ROUTEWISE_HEALTH_TOKEN`, then have a free monitor (UptimeRobot, Better Stack) call `/api/v1/health` with that Bearer token every 5 minutes and email you on failure.
8. **Prices, refund policy and what the pilot price covers.** Decide and write the final text in `docs/PILOT-OFFER.md` section 3 (draft figures only). Decide how you take payment (Stripe account in your US or PK entity, or invoice by hand for the first pilots).
9. **Terms, privacy and data-processing pages** (drafted: `/terms`, `/privacy`, `/dpa`; follow `docs/LEGAL-REVIEW.md` for the facts to fill in and the questions for the lawyer) that name who runs the service, where data is stored, how long it is kept, how a customer asks for deletion, and who to contact. Have a lawyer check them for each country you sell in. The text in `docs/PILOT-OFFER.md` is a starting draft, not legal advice.
10. **The details customers see about you**: operator name, address, contact email. These appear on the sign-up and invoice screens (open decision E).
11. **Facebook / Meta app, only if a pilot business runs Facebook lead ads.** One app for every customer: set `ROUTEWISE_META_APP_SECRET` and `ROUTEWISE_META_VERIFY_TOKEN`, put the app through Meta's review and business verification (this takes days to weeks, start early). Until approved, pilots use the website form, which needs no approval.
12. **WhatsApp Business account, only when a pilot needs real WhatsApp sending.** Needs a Meta business account, a phone number, and approved message templates (`ROUTEWISE_MESSAGING_DRIVER=cloud`). Until then conversations are recorded, and any sending stays labelled "Recorded only", never "Sent".

### Before the pilot, once the server exists (the software cannot do these for you)

13. **Production server settings for the installable app.** Serve `sw.js` and `manifest.webmanifest` with `Cache-Control: no-cache` so updates are picked up, and make sure `/sw.js` is served from the site root over https.
14. **Test HubSpot and Pipedrive with one real client account each** (or free developer accounts): connect, press "Test the connection", copy one lead, check the contact, note and Lead Inbox entry. The tests only prove the code follows the vendors' documented answers. For a Google Sheet, paste the script from `docs/CONNECTORS.md` into a test sheet and send one lead.
15. **Run one booking end to end on the real site:** turn the booking page on, book a time from a phone with a real email address, check the confirmation email arrives, cancel with the link, check the owner is told. Then add the booking link to the pilot business's website or Google profile.
16. **Each pilot business's setup (about 20 minutes with them):** opening hours for the booking page, Google review link (Settings > Reviews), business name in messaging settings (it appears on every customer email and the booking page; it shows a generic default until set), closed days for holidays, and who the owners are.
17. **Two real people on the team sign in on their phones**, install the app to the home screen, and add their private calendar address (Settings > My calendar). This is the quickest way to find what confuses a non-technical user.
18. **Decide SMS and missed-call text-back.** If the first pilots are home-service or clinic businesses that live on phone calls, missed-call text-back is the feature they will ask for first. It needs a phone provider account in your name, and USA numbers need carrier registration, which takes days to weeks. Starting that registration early costs nothing.
19. **Switch on deletion after a workspace ends.** The job is built and tested but off. Set `ROUTEWISE_AUTO_DELETE=true` on the server once the lawyer agrees "30 days to export, then deletion", and run `php artisan workspaces:delete-ended --dry-run` once to see what it would delete. Owners are emailed 7 days before.

### Who to talk to first
You have no client companies yet. The route from the locked plan: your own past Corehives clients, then people you know who run a clinic, salon, home-service or property business, then the secret-shopper test in `docs/PILOT-OUTREACH.md`. Start with the free reply-speed check; it needs no server and no account. Only offer a paid pilot to someone who has seen their own number and said they want it every Monday.

## Part 3. Go / no-go for opening the first pilot

All must be YES:
- [ ] Production server on HTTPS, debug off, real database
- [ ] A test email reaches your own inbox from the real sender address
- [ ] Health check shows scheduler alive and queue worker running
- [ ] A backup was made and restored once on this machine
- [ ] A lead submitted through the pilot's real website form appears on the Today screen and the owner receives the alert
- [ ] A fake broken source (wrong key) shows the banner and sends the admin email
- [ ] Terms, privacy text and price are final and approved by you
- [ ] The final product name is chosen and cleared, and the screens and emails use it
- [ ] The test email key is deleted and a production key is in use
- [ ] One booking was made and cancelled on the real site, with real emails received
- [ ] One lead reached a test HubSpot, Pipedrive or Google Sheet, if any pilot uses one
- [ ] The installed app opened on a real phone over https
- [ ] You decided whether the pilot starts without SMS and missed-call text-back
- [ ] You know the person's name and phone number to call if something breaks in the first week

## Part 4. Pilot rules (from the build verdict)

- The first plan was to open after four modules. You decided instead that everything already decided is built first, and that is now true except SMS and missed-call text-back (Part 1b). Those wait for your phone provider account; do not hold the pilot for them unless the first businesses depend on phone calls (item 18).
- At least four active businesses and two who are willing to keep paying before the next four modules are built.
- Never promise revenue, a response time or that leads will not be missed. Promise that the product shows exactly which ones were.
- Claude never contacts any business. You send every message, make every call, accept every payment and sign every agreement.
