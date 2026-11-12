# Pilot launch checklist

Purpose: everything that must be true before the first paying pilot business is let in.
Split in two: what the software already proves (checked by Claude, repeatable), and what only the owner can do (accounts, money, law, people).
Nothing here is sent, published or paid for by Claude. Drafts for the pilot offer and onboarding are in `docs/PILOT-OFFER.md`; the weekly scorecard is in `docs/PILOT-METRICS.md`.

## Part 1. Verified in the software (13 Nov 2026)

| Check | Result |
|---|---|
| Full test suite | 1017 of 1017 pass |
| Production boot (`php artisan optimize`: config, routes, views, events cached) | passes, 248 routes |
| Dependency security audit (`composer audit`) | 6 advisories found in Symfony packages (http-foundation, http-kernel, routing); updated, now **no advisories** |
| Four pilot-gate modules (lead capture + health, Monday report, message logging, next steps + chase) | built, tested, and walked through in a browser at phone, tablet, desktop, dark mode and right-to-left |
| Honest-state rule | "contacted" is only set by a person; automatic replies never count; failed sends show red |
| Never-silent rule | broken lead source raises a banner and an admin email; lists show a notice instead of cutting rows |

Run again before every release: `composer audit`, `php artisan test`, `php artisan optimize` then `php artisan optimize:clear` (on a dev machine).

Known local-only warnings from `php artisan routewise:health` (these disappear on a real server once Part 2 is done): no scheduler heartbeat, low disk space on the dev laptop, no backup passphrase, mail only written to the log.

## Part 2. Only the owner can do these

Order matters: items 1 to 6 are required before any pilot business signs in. Items 7 to 12 can follow in the first week.

### Required before the first pilot

1. **A server and a web address with HTTPS.**
   Any small Linux server or the existing Docker setup (`Dockerfile`, `render.yaml`). Point a domain at it, turn on HTTPS, set `APP_ENV=production`, `APP_DEBUG=false`, a fresh `APP_KEY`, and `APP_URL` to the real address. Use a real database (MySQL or Postgres), not the dev SQLite file.
   Why only you: it needs your payment method and your domain registrar.
2. **A product name you are willing to keep.**
   The name "Routewise" is not cleared. Search the trademark registers in the USA, UK and UAE and check the .com and social handles before printing it on invoices, the sign-up page or outreach. Changing it later costs more than checking now.
3. **An email sending service** (Resend, Postmark, Amazon SES or your own SMTP).
   Set `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`. Verify your sending domain (SPF and DKIM) with the provider. Without it, new-lead alerts, the Monday report and next-step reminders are only written to a log and nobody receives them. This is the single most important item: the product's promise is that a person is told.
4. **A real manager and operator email.**
   `ROUTEWISE_MANAGER_EMAIL` (who is told when something escalates and no one owns it) and `ROUTEWISE_ALERT_EMAIL` (you, the operator: health alerts).
5. **The two background jobs running all the time.**
   A cron entry `* * * * * php /path/artisan schedule:run` (or `php artisan schedule:work` under a process manager) and a queue worker (`php artisan queue:work`). Without the scheduler no deadline is checked, no Monday report is sent, no reminder goes out. After starting, `php artisan routewise:health` must say the scheduler is alive.
6. **Backups that leave the machine.**
   Set `ROUTEWISE_BACKUP_PASSPHRASE` (16 or more characters, kept in a password manager, not in the repository) and `ROUTEWISE_BACKUP_KEEP`. Copy the encrypted files to a second place every night (another provider or storage bucket). Run one restore drill on the production machine (`docs/OPERATIONS.md`) and write down the date. Customer data is the product; losing it ends the pilot.

### In the first week

7. **Uptime monitor.** Set `ROUTEWISE_HEALTH_TOKEN`, then have a free monitor (UptimeRobot, Better Stack) call `/api/v1/health` with that Bearer token every 5 minutes and email you on failure.
8. **Prices, refund policy and what the pilot price covers.** Decide and write the final text in `docs/PILOT-OFFER.md` section 3 (draft figures only). Decide how you take payment (Stripe account in your US or PK entity, or invoice by hand for the first pilots).
9. **Terms and privacy pages** that name who runs the service, where data is stored, how long it is kept, how a customer asks for deletion, and who to contact. Have a lawyer check them for each country you sell in. The text in `docs/PILOT-OFFER.md` is a starting draft, not legal advice.
10. **The details customers see about you**: operator name, address, contact email. These appear on the sign-up and invoice screens (open decision E).
11. **Facebook / Meta app, only if a pilot business runs Facebook lead ads.** One app for every customer: set `ROUTEWISE_META_APP_SECRET` and `ROUTEWISE_META_VERIFY_TOKEN`, put the app through Meta's review and business verification (this takes days to weeks, start early). Until approved, pilots use the website form, which needs no approval.
12. **WhatsApp Business account, only when a pilot needs real WhatsApp sending.** Needs a Meta business account, a phone number, and approved message templates (`ROUTEWISE_MESSAGING_DRIVER=cloud`). Until then conversations are recorded, and any sending stays labelled "Recorded only", never "Sent".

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
- [ ] You know the person's name and phone number to call if something breaks in the first week

## Part 4. Pilot rules (from the build verdict)

- Open the pilot after the first four modules; do not wait for SMS, missed-call text-back, booking or duplicate merge.
- At least four active businesses and two who are willing to keep paying before the next four modules are built.
- Never promise revenue, a response time or that leads will not be missed. Promise that the product shows exactly which ones were.
- Claude never contacts any business. You send every message, make every call, accept every payment and sign every agreement.
