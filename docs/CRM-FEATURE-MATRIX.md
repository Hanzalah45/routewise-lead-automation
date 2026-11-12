# CRM feature matrix: what 37 competing products offer, and where Routewise stands

Researched 13 Nov 2026 by five parallel research passes, each reading the vendors' OWN features and pricing pages (and a few official help pages).
Routewise status comes from `docs/MODULE-CHECKLIST.md` and a check of the models and services in the code on the same day.
This is a working document for the owner's decisions. Nothing here is a promise to customers.

## How to trust this document (read first)

- The research tool returned summaries of pages, not the pages. A feature marked **not found** means "not on the pages that loaded", never "the product lacks it".
- **claimed** means only a search-result snippet or a vendor blog said it. Treat it as unverified.
- Pages that failed to load (403 or 404) and what that left thin: **Pipedrive** (pricing and features pages blocked; most of its rows are claimed), **Agile CRM** (every page blocked; almost empty, snippets some from 2018), **vCita** (all claimed), Less Annoying CRM, Kommo, GoHighLevel, Folk, Copper, Insightly (features pages 404; thin), ServiceTitan (one page 404).
- Prices are the lowest paid tier per user per month unless stated, as shown on the page on 13 Nov 2026. Several pages disagree with themselves (HubSpot $7 / $10 / $20; Close and Odoo did not say which of two figures is monthly). Confirm before quoting any price.
- The six vendors verified earlier (Jobber, Housecall Pro, Workiz, ServiceM8, Pabau, Cliniko) are in `docs/MODULE-CHECKLIST.md` and are not repeated here.
- No list proves nothing is missing. The first pilots are the final test.

## 1. The 37 products

| Group | Product | Lowest paid price | Free tier | How well covered |
|---|---|---|---|---|
| Big general | Zoho CRM | per-user price not shown (CRM Plus from $20) | yes, 3 users | partial |
| | HubSpot (Sales Hub) | $7 to $20 seat (pages disagree); Pro $90; Ent $150 | yes, 2 users | good |
| | Salesforce Sales Cloud | $25 (Starter), $100, $195, $395, $550 | none | partial |
| | Microsoft Dynamics 365 Sales | $65, $105, $150 | none (30-day trial) | good |
| | Freshsales | $9, $39, $59 | not on pricing page | good |
| | Pipedrive | claimed $14, $39, $59, $79 | none found | weak (pages blocked) |
| Small business | Close | $9 or $19 (unclear), up to $149 | none | good |
| | monday CRM | $12, $17, $28 | none | good |
| | Copper | $23 to $29, $59 to $69, $99 to $134 | none | partial |
| | Insightly | $29, $49, $99 | none | partial |
| | Capsule | $18, $36, $54, $72 | yes, 2 users, 250 contacts | good |
| | Less Annoying CRM | $15 single plan | none (30-day trial) | thin |
| | Nutshell | $13, $25, $42, $59, $79 | none | good |
| | Zoho Bigin | $7 to $9, $12 to $15, $18 to $21 | yes, 1 user, 500 records | good |
| All-in-one | Keap | from $320 a month (2 users) | none | good |
| | ActiveCampaign | price not shown | none | partial |
| | GoHighLevel | $97, $297, $497 a month per account (unlimited users) | none | partial |
| | Bitrix24 | per company: $49 to $69 (5 users) up to $399 to $579 | yes, basic | good |
| | Odoo CRM | $8.95 or $11.20 (unclear) | yes, one app | partial |
| | Kommo | $25, $35, $45 (6-month minimum) | none | partial |
| | Salesmate | $23, $39, $63 | none | good |
| | Agile CRM | claimed about $9 | claimed 10 users | very weak |
| Modern and lead-response | Attio | $34 to $40 workspace-based, Pro $100 to $125 | yes, 3 users | good |
| | Folk | $24, $48, $80 | none described | partial |
| | Streak | $49, $69, $129 | yes (email tools only) | good |
| | Follow Up Boss | $58 to $69, then $416 to $499 for 10 users | none | good |
| | LeadSquared | only marketing prices read ($1,200 / $2,000 a year) | none | partial |
| | Podium | not published | none | partial |
| | Birdeye | not published | free tools only | partial |
| | Thryv | $99, $399 a month | unclear | partial |
| Field service and others | ServiceTitan | not published | none | partial |
| | FieldPulse | not published | none | partial |
| | Zendesk Sell | $19, $55, $115, $169 (being retired 31 Aug 2027; Pipedrive named as successor) | none | partial |
| | vCita | claimed $35, $54, $93 | none | claimed only |
| | Calendly (routing parts) | $10, $16; Ent from $15k a year | yes | partial |
| | Smartlead | $39, $94, $174, $379 a month | none | partial |
| | Lemlist | $69, $109 a month | none | partial |
| | Instantly | $47 to $555 a month (page conflicts) | none | partial |

## 2. The market in six sentences

1. Almost every product has the same core: contacts, companies, deals in a visual pipeline, tasks and reminders, email, simple reports, a phone app, an API and an integrations marketplace.
2. Calling, texting and AI are now sold as extras on top (usage-billed), and almost everyone has added an AI assistant and a connector for ChatGPT or Claude.
3. Only two products had a documented rule that takes a lead away from a person who did not reply in time: **Follow Up Boss** (first-to-claim with a cap of 30 minutes, ponds, reassign automations) and **LeadSquared** (a reply timer, automatic reassignment with a fresh timer, a maximum number of attempts, then a fallback user).
4. **Podium** confirms missed-call text-back on its own page; GoHighLevel lists it; Birdeye and vCita only by snippet.
5. Birdeye reports average and median response time per user; no product's pages showed a weekly "missed leads" owner report with honest states (queued, sent, delivered, read), but pages that did not load could hide one.
6. The all-in-one products (GoHighLevel, Bitrix24, Odoo, Keap, Thryv, HubSpot) win by breadth. They are also the ones where a small business gets lost, which is the "bloated CRM" risk already recorded in the product verdict.

## 3. Feature inventory with Routewise status

Status words: **BUILT**, **PARTIAL**, **PLAN #n** (place in build order v3), **LATER**, **NO** (deliberate: another kind of product), **MISSING** (not built, not yet planned), **CHECK** (verify before the first pilot).
"Who" lists examples, not every product. "Floor" = nearly every product has it, so a buyer will expect it. "Edge" = few have it. "Skip" = outside our position.

### 3.1 Getting leads in
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Website form | HubSpot, Zoho, Freshsales, Nutshell, Keap, GoHighLevel, Bitrix24, Insightly, Close, Salesmate, Copper | **BUILT** | Floor |
| Landing pages and funnels | HubSpot, GoHighLevel, Keap, Nutshell, Bitrix24, ActiveCampaign, Insightly | NO (marketing) | Skip |
| Live chat and chatbot | HubSpot, Freshsales, Salesmate, Nutshell, Kommo, Bitrix24, Podium, Birdeye, Odoo, LeadSquared | MISSING (webchat) | Often expected; decide |
| Facebook and Instagram lead ads | Zoho Bigin, Kommo, Bitrix24, Follow Up Boss, LeadSquared, GoHighLevel | **BUILT** (not run on a live account) | Floor for our market |
| Google Ads lead forms | Zoho Pro, GoHighLevel, Bitrix24, LeadSquared | **BUILT** (not run live) | Floor for our market |
| Marketplace leads (Angi, Thumbtack, Yelp) | ServiceTitan, Thryv (Yelp quote), Workiz | LATER (email parsing) | Edge |
| WhatsApp or Instagram DM capture | Kommo, Bitrix24, GoHighLevel, Nutshell add-on, Folk | **PLAN** (WhatsApp click-to-chat) | Edge |
| Email parsing into a lead | Kommo, Odoo, Follow Up Boss, LeadSquared | LATER | Edge |
| Business card scanner | Copper, Kommo, Insightly, GoHighLevel, Bigin, Folk | NO | Skip |
| Ad and campaign tracking (utm, click ids) | Kommo, Follow Up Boss, Nutshell, Close, HubSpot | **BUILT** | Floor |
| Call tracking numbers | ServiceTitan, Thryv, LeadSquared, GoHighLevel | PARTIAL, with #6 | Edge |
| Lead database or enrichment (sold by credits) | Close, Instantly, Lemlist, Attio, Folk, monday, Smartlead | NO | Skip |
| CSV import / export / webhook in | all | **BUILT** | Floor |
| Zapier or Make connector | most | LATER | Floor soon |

### 3.2 Contacts, companies, deals, pipelines
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Contacts, companies, deals | all | **BUILT** | Floor |
| Visual pipeline (Kanban) | all | **BUILT** | Floor |
| More than one pipeline | most paid tiers | LATER (checklist: one pipeline today) | Floor on paid tiers |
| Tags, saved lists and filters ("Smart Views") | Close, Capsule, Follow Up Boss, Salesmate, LeadSquared, Folk | MISSING (tags LATER, saved filters MISSING) | **Floor, add small** |
| Custom fields | nearly all | **PLAN #5** | **Floor** |
| Custom objects or modules | Zoho, HubSpot Ent, Attio, Close Scale, Salesmate Business | NO | Skip |
| Lead scoring | HubSpot, Freshsales, Pipedrive (claimed), Insightly, Keap, LeadSquared | **BUILT** (scoring rules; call scoring) | Floor |
| Duplicate detection and merge | HubSpot Pro, Close, Folk, Salesmate, Odoo, Freshsales | PARTIAL (flagged at intake); merge **PLAN #10** | Floor |
| 360-degree timeline of everything per person | Freshsales, Close, Capsule, monday, Attio | **BUILT** (lead page feed) | Floor |
| Process enforcement (required fields per stage, blueprints) | Zoho, HubSpot, Streak Ent, Close Scale | PARTIAL (forced next step, close reasons) | Edge |
| Win and loss reasons, renamable stages | Capsule, Freshsales, Close | **BUILT** | Floor |
| Deal splits, buying groups, deal plans | HubSpot, Salesmate, Salesforce | NO | Skip |
| Territories | Zoho Ent, Freshsales Pro, Nutshell, Insightly | NO | Skip |

### 3.3 Tasks, activities, calendar, booking
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Tasks and follow-up reminders | all | **BUILT** | Floor |
| Daily digest of what is due | Less Annoying CRM, Capsule, Close | **BUILT** (Today queue and next-step email) | Floor |
| Repeating task sequences (Tracks, cadences) | Capsule, Zoho, Close, Nutshell | **BUILT** as human "chase" reminders that stop on reply | Edge |
| Calendar sync (Google, Outlook) | most | MISSING (two-way sync only with #9; file download today) | Floor |
| Calendar grid view | many | MISSING (lists and Today queue) | Floor, LATER |
| Meeting scheduler / booking page | HubSpot, Calendly, Nutshell Pro, Close, Salesmate, Kommo, vCita, Thryv, GoHighLevel | **PLAN #9** | Floor for appointment businesses |
| Appointment reminders, waitlist, no-show recovery | vCita, GoHighLevel, Birdeye, Kommo, Pabau | **PLAN #9** | Edge |
| Meeting notetaker and call summaries (AI) | HubSpot, Close, Freshsales, monday, Streak, Folk, Calendly | PARTIAL (Zoom call summaries) | Fast-moving; LATER |
| Time tracking, Gantt, project management | Bitrix24, Insightly, Capsule project boards, Copper | NO | Skip |

### 3.4 Email
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Two-way sync with the person's own mailbox | nearly all | PARTIAL (inbound address and team BCC); full sync LATER | **Floor** |
| Email templates and snippets | nearly all | **MISSING** (planned inside #4, not built) | **Floor, build first** |
| Open and click tracking | HubSpot, Close, Streak, Pipedrive, Copper | NO (privacy and honest-state rule) | Skip, decide |
| Sequences (automatic multi-step email) | HubSpot, Close, Freshsales, Pipedrive, Nutshell Pro, Attio Pro, Folk | NO by decision; human-sent chase built | Skip |
| Mass or campaign email | HubSpot, Keap, ActiveCampaign, Zoho, Bitrix24, Copper | NO | Skip |
| Shared inbox | HubSpot, Capsule, Salesmate, Follow Up Boss, Nutshell | **BUILT** (inbox) | Floor |
| Deliverability tooling | Smartlead, Lemlist, Instantly | NO | Skip |

### 3.5 Phone, SMS, WhatsApp, chat inbox
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Click-to-call and call logging | Close, HubSpot, Zoho, Salesmate, Follow Up Boss, Bitrix24, Pipedrive | **BUILT** (Zoom dialer) | Floor |
| Real phone line with recording | Close, HubSpot, Freshsales, Podium, Follow Up Boss, Salesmate, ServiceTitan, Kommo | **PLAN #6** | Floor in US and UK |
| Two-way SMS | Close, Freshsales, Follow Up Boss, Nutshell add-on, Podium, Birdeye, ActiveCampaign add-on, Keap, GoHighLevel, ServiceTitan | **PLAN #6** | **Floor in US and UK** |
| WhatsApp inbox | Freshsales, Kommo, Bitrix24, ActiveCampaign, GoHighLevel, LeadSquared, Nutshell add-on, Odoo | **BUILT** (recorded honestly; real sending needs Meta approval) | Floor in UAE |
| Instagram, Messenger, Telegram inbox | Kommo, GoHighLevel, Nutshell add-on, Bitrix24 | LATER or NO | Edge |
| Missed-call text-back | Podium (own page), GoHighLevel; others claimed | **PLAN #7** | Edge, strong for home services |
| Power dialer, voicemail drop, call coaching | Close, HubSpot, Salesmate, Smartlead | NO (dialer dropped by verdict) | Skip |
| Unified inbox across channels | Podium, Birdeye, Kommo, GoHighLevel, Nutshell add-on | **BUILT** (WhatsApp and email) | Edge |
| Response-time report by user | Birdeye, Follow Up Boss (claim), LeadSquared | **BUILT** | Edge |

### 3.6 Automation and routing
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Workflow builder | HubSpot, Zoho, Salesforce Flow, Pipedrive, Close, Freshsales, monday, Insightly | PARTIAL (3 triggers, 4 actions) | Floor; extend LATER |
| Lead assignment, round robin | Salesforce, Nutshell Growth, Follow Up Boss, LeadSquared, Freshsales, Insightly | **BUILT** (with capacity limits) | Floor |
| First-to-claim, ponds | Follow Up Boss | not planned | Edge |
| Reply deadline, then reassign | LeadSquared, Follow Up Boss (recipe) | **BUILT** (escalation, auto-reassign, Today queue) | **Edge, our core** |
| Business hours and after-hours rules | Close workflows, Podium | **BUILT** hours; holidays **CHECK** | Floor for us |
| Automated review requests | Keap, GoHighLevel, Podium, Birdeye, Thryv | **PLAN #8** | Edge, strong for home services |
| AI agents that answer or book | Podium, Birdeye, Close, Kommo, GoHighLevel, Freshsales, Thryv | NO for now (honest-state rule) | Skip for now |

### 3.7 Reporting
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Standard dashboards and activity reports | all | **BUILT** | Floor |
| Custom reports and dashboards | HubSpot Pro, Zoho, Salesmate Pro, Copper Business, monday | NO (fixed reports) | Floor on paid tiers |
| Sales forecasting | HubSpot Pro, Zoho, Salesforce, Dynamics, Close, Salesmate, Pipedrive | PARTIAL (pipeline value) | Floor in mid-market |
| Lead-source ROI and attribution | Nutshell, Kommo, Follow Up Boss, Freshsales | **BUILT** (sources report; win rate by source **CHECK**) | Floor |
| Leaderboards and goals | Close, HubSpot, Salesmate, Follow Up Boss | PARTIAL | Edge |
| Owner "where did enquiries go missing" report, weekly email | not found on any fetched page; LeadSquared frames "zero lead leakage" | **BUILT** (Monday report) | **Edge, our core** |
| Natural-language data questions (AI) | Attio, Close, Zoho, monday | NO | Fast-moving |

### 3.8 Quotes, invoices, payments, products
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Quotes and proposals | Zoho, HubSpot, Salesforce, Dynamics, Nutshell add-on, monday, Odoo, GoHighLevel, ServiceTitan, FieldPulse | NO (integrate later) | Floor for field service; skip for us |
| Invoices and online payments | Keap, GoHighLevel, Thryv, Bitrix24, vCita, FieldPulse, ServiceTitan | NO (Stripe only for our own billing) | Skip |
| Product catalog and price books | Zoho, Salesforce, Freshsales, Odoo, Salesmate | NO | Skip |
| E-signature | HubSpot, Bitrix24, Zoho Sign, Pipedrive (claimed) | NO | Skip |
| Accounting integration (QuickBooks, Xero) | Insightly, Capsule, Close, Copper, Bigin | NO | Edge; LATER |

### 3.9 Marketing and service
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Email, SMS and social campaigns | HubSpot, Keap, ActiveCampaign, GoHighLevel, Bitrix24, Thryv, Podium | NO (decision) | Skip |
| Listings, SEO, reputation pages | Thryv, Birdeye, GoHighLevel | NO | Skip |
| Ticketing, help desk, SLAs, knowledge base | HubSpot, Zoho, Insightly Service, Salesmate, Odoo, Freshsales, Birdeye | NO | Skip |
| Customer portal | Zoho Pro, ServiceTitan, vCita, Thryv, Birdeye | NO | Skip |
| Surveys and NPS | Kommo, Salesmate, Birdeye | NO | Skip |

### 3.10 Mobile, integrations, customization, team, data
| Feature | Who | Routewise | Class |
|---|---|---|---|
| Native iOS and Android app | nearly all | mobile web **BUILT**, installable app (PWA) LATER | **Floor** |
| Offline mode | Salesforce, Freshsales, LeadSquared | NO | Skip |
| Public API and webhooks | nearly all | **BUILT** (webhooks, API) | Floor |
| Marketplace or integration directory | HubSpot, Salesforce, Zoho, Pipedrive, Kommo, Bitrix24 | NO; connectors LATER | Floor for big players |
| Connector for ChatGPT or Claude (MCP) | Attio, Close, Streak, Capsule, Nutshell, Insightly, Folk, Smartlead, Lemlist, Bitrix24 | LATER | Fast-moving |
| Push leads to the client's own CRM or sheet | n/a | PARTIAL (generic gateway); ready connectors PLAN after #4 | Our "layer" idea |
| Roles, custom roles, field-level permissions | most paid tiers | **BUILT** (roles, custom roles) | Floor |
| SSO and 2FA | most | 2FA **BUILT**; SSO NO | Floor for larger customers |
| Audit log | Insightly Ent, Salesmate Ent, Nutshell Business, Freshsales Ent, Zoho | **BUILT** | Floor on top tiers |
| Backups and restore | Salesforce Adv, Bitrix24, Kommo Ent, Capsule (restore deleted 30 days) | **BUILT** (encrypted nightly, weekly drill) | Floor |
| Trash and undo for deleted records | Capsule (30 days) | **MISSING** (planned small) | Floor, build |
| Export and delete one person's data | privacy laws; Freshsales, Close, Folk mention GDPR | PARTIAL (account export exists); per-person delete **CHECK before pilot** | **Floor (legal)** |
| Compliance badges (SOC 2, HIPAA, ISO) | Close, Folk, Nutshell, Zoho, LeadSquared, monday | NO (operating task, not a feature) | Edge for larger customers |
| Search across everything in one box | most | MISSING | Floor, small |
| Comments and @mentions on a record | Capsule, Folk, Close, monday, Bigin | MISSING (notes only) | Floor soon |
| Per-person alert settings (quiet hours) | Jobber, Kommo | PARTIAL (**CHECK**) | Floor soon |
| Languages and right-to-left | Zoho, Freshsales, Lemlist | RTL **BUILT**, translations LATER | Edge for UAE |
| Free tier or no-card trial, month-to-month | Capsule, Bigin, Attio, HubSpot, Streak | **BUILT** (trial); policy to decide | Positioning |

## 4. What this means for Routewise

### 4.1 Where we are already ahead or different
Reply timers per lead, escalation and automatic reassignment, the Today queue, honest "contacted" (a person must do it), connection watch, the Monday report, the forced next step with chase that stops on reply, and the reply-speed check from a file. Of the 37 products, only Follow Up Boss and LeadSquared documented anything close to the first two, and both are built for other kinds of teams (real estate and education or finance). That is a real gap in the market for small teams, but it rests on pages that loaded and on three assistants' views. The paid pilots are the test.

### 4.2 Floor features a buyer will expect that we do not have yet (build these, they are small)
1. Saved reply templates (text and email)
2. Tags and saved filters, plus one search box
3. Custom fields (**PLAN #5**) and bulk reassign (#5)
4. Comments and @mentions on a lead
5. 30-day trash with undo; delete or export one person's data (legal, before the pilot)
6. Per-person alert settings, holidays in business hours
7. Two-way calendar sync with Google or Outlook and an installable phone app (PWA)
8. Two-way SMS and a real phone line (#6) for the US and UK
9. Exact-match duplicate merge (#10)
10. A ready connector to HubSpot, Pipedrive or Google Sheets for customers who keep their old CRM ("layer mode")

### 4.3 Where chasing Zoho or HubSpot would hurt us
Marketing campaigns, landing pages, sequences, quotes and invoices, inventory, tickets and help desk, projects and time tracking, custom objects, territories, forecasting depth, dialers, a marketplace, an ERP suite. All of these exist in the leaders and in all-in-one products. Building them would repeat the "bloated CRM" trap the three assistants warned about, and we would still be years behind. The recommendation stays: be clearly best at one workflow (no enquiry is missed, and the owner can prove it), and reach a floor of the 10 items above.

### 4.4 Things to decide (owner)
- Webchat widget: several products have it; it feeds the same reply timer, but it is a new channel to maintain.
- Open and click tracking in email: common in rivals, but it conflicts with the honest-state rule (a tracking pixel is not proof a person read it).
- AI that answers customers: Podium, Birdeye, Close and Kommo sell it. Our rule so far is that a machine reply never counts as first contact; an AI receptionist could still be offered as an extra with that rule kept.
- A free tier: Capsule, Bigin, Attio and HubSpot have one. We have a trial only.
- Market niches worth watching: Zendesk Sell customers must leave by 31 Aug 2027; Zendesk named Pipedrive as the successor.

## 5. Suggested next step
Add the 10 floor items above to `docs/MODULE-CHECKLIST.md` as a short "parity floor" list, build them after the pilot gate in the order: templates, tags and saved filters, trash and undo, per-person data deletion, comments, then SMS (#6) and the rest. This is a proposal; the owner decides the order.
