# Legal texts: what is drafted, what you must supply, what a lawyer must decide

The drafts are on the website (pages `/terms`, `/privacy`, `/dpa`; text in `resources/views/site/pages/`). They describe what the product really does today, in plain language.
They are **not legal advice** and show a "Draft" banner until you finish the steps below. Claude cannot make them final: only you and a lawyer can.

## 1. Facts only you can supply (set in `.env`, then they appear on the pages)

| Setting | What |
|---|---|
| `SITE_LEGAL_ENTITY` | Legal name of the company that runs the service (for example the US or Pakistani entity) |
| `SITE_LEGAL_ADDRESS` | Its registered address |
| `SITE_LEGAL_EMAIL` | Mailbox for legal and privacy requests (monitor it; the policy promises a reply within 30 days) |
| `SITE_HOSTING_PROVIDER`, `SITE_HOSTING_COUNTRY` | Who hosts and where the data sits |
| `SITE_MAIL_PROVIDER` | Who sends the email (for example Resend) |
| `SITE_GOVERNING_LAW` | The governing law and courts sentence |
| `SITE_PILOT_PRICE`, `SITE_REFUND_RULE` | The price and billing sentence; the refund rule |
| `SITE_LEGAL_FINAL=true` | Set last, only after the lawyer has approved. The draft banner disappears only when this is true **and** every fact above is filled in |

Until a fact is set, the page shows it highlighted as "to be confirmed", and the banner lists what is missing, so nobody mistakes the draft for a finished text.

## 2. Promises in the texts that you must make true before you publish
- Nightly encrypted backups, 14 copies kept, restore drill done (pilot checklist item 6).
- A mailbox that is read, and a reply within 30 days to privacy requests; a person who can act on a breach and tell customers within 72 hours.
- 30 days to export after a workspace ends, then deletion. (The job exists: `workspaces:delete-ended`, daily. It deletes only when `ROUTEWISE_AUTO_DELETE=true`, so switch that on at launch once the lawyer agrees the 30 days. Owners are emailed 7 days before.)
- Two-factor sign-in recommended to owners; sub-processor change notices by email 30 days ahead.
- The product name in the texts follows `APP_NAME`; the rest of the website is renamed in the one rename pass.

## 3. Questions for the lawyer (take this page)
1. **Entity and roles.** Which company contracts with customers (US or Pakistan)? Is the processor/controller split in the terms right for how the product is used? Do we also need a short "controller" notice for people who book on a customer's page, or is the customer's notice enough?
2. **Governing law and courts** for customers in the USA, UK and UAE. Is one law and one court fine, or do consumer-style rules force local law for some customers?
3. **Liability cap and indemnity** (12 months of fees, USD 100 on a free trial; customer indemnifies us for unlawful contacting). Acceptable in each country? Anything unenforceable?
4. **Messaging law.** Is the wording on consent, CAN-SPAM, TCPA, PECR and UAE rules enough, given that the customer, not we, sends? Is it safe to send booking confirmations and reminders on the basis of the "agree to be contacted about this booking" tick box? Is the review request wording safe (only people who agreed, a person presses Send)?
5. **GDPR and UK GDPR.** Do we need an Article 27 representative or a UK representative? A data protection officer? Does the 72-hour breach promise to customers fit our own duties? Which transfer mechanism applies to our host and email provider?
6. **US state privacy laws** (CCPA/CPRA and others): is our "service provider" wording and our no-sale statement enough?
7. **UAE and Pakistan.** Do the UAE PDPL and Pakistan's data protection rules need extra wording or registration?
8. **Retention.** Are 30 days after the end plus about 14 days in backups acceptable? Is keeping invoices (tax) wording right?
9. **Health or other sensitive data.** Clinics are a target market. The terms say do not upload special-category data unless agreed in writing. Do we need a separate health-data agreement (for example a BAA in the USA) before selling to clinics?
10. **Recording and calls.** The product can store call records and, when switched on, recordings and transcripts. Do we need extra wording on recording consent per country?
11. **AI reader.** It is off by default, and sends enquiry text to the AI provider when switched on. Is the wording enough? Any duty to label it?
12. **Trademark and product name.** Final name clearance (USA, UK, UAE) and who owns the mark (see `docs/NAME-SHORTLIST.md`).
13. **Cookies.** Only essential cookies, no banner. Confirm that is lawful as written in each country.
14. **Accessibility and consumer rules** for the public booking page, if a customer's own customers count as consumers.

## 4. After the lawyer
Apply the changes in the three Blade files, fill the `.env` facts, set `SITE_LEGAL_FINAL=true`, and check the pages once on a phone. Tests (`tests/Feature/LegalPagesTest.php`) confirm the banner logic, escaping, the highlighted gaps and that the name follows config.
Then replace section 3 and 4 of `docs/PILOT-OFFER.md` with the final text, so the offer and the website say the same thing.
