# Billing and entitlements

Status: the **backend is built; nothing can be bought online.** No payment provider is connected, and no card data is ever handled
by Routewise.

## What exists

| Part | Where | What it does |
|---|---|---|
| Plan definitions | `config/plans.php` | Plans and their limits. `purchasable` is `false` for all of them. Starter and Growth are drafts with placeholder limits and no published price. |
| Entitlements | `App\Services\Billing\Entitlements` | The one place limits are decided and usage is counted, always inside one workspace. |
| Enforcement | actions and intake | Members (including pending invitations), lead sources, contacts and leads per month are enforced in the backend. |
| Read-only state | `Workspace::isReadOnly()`, `RequireWorkspace` | An ended trial or an expired plan stays readable; nothing can be changed. |
| Subscriptions | `subscriptions`, `billing_events` tables | A workspace's paid period and an event log. Platform-level, not tenant-scoped. |
| Granting a plan | `php artisan routewise:grant-plan <slug> <starter\|growth> --days=30 --reference=INV-1` | An operator switches a plan on for a period, for example after an invoice is paid outside the app. |
| Expiry | `php artisan billing:expire` (hourly) | Ends paid periods that ran out: the workspace becomes read-only. Nothing is deleted. |
| Provider seam | `App\Services\Billing\BillingProvider`, `BillingManager` | Add a payment provider by implementing the interface and listing it in `BillingManager`. The default is `none`; unknown names fall back to `none`. |
| Billing page | `/billing` (admins and owners) | Plan, trial or period end, usage against limits, and an honest "payment not available yet". |

## How limits behave (no silent failures)

- Inviting past the member limit, creating a source past the source limit, or adding a contact past the contact limit is refused
  with a message that names the limit.
- A CSV import skips new contacts past the limit and lists the lines with the reason.
- A lead that arrives when the contact limit is reached is stored and marked "dead" with a clear reason, so it can be retried
  after the plan changes.
- A lead sent past the monthly lead limit is answered with HTTP 429 `plan_limit_reached`, logged in Deliveries, and **not stored**,
  so the sender can retry after the plan changes. This is a deliberate choice; the alternative (store everything) would let a
  limit be exceeded without bound.

## Choosing a payment provider (not done; needs a person)

Routewise's entity location decides which providers can pay out to it, and that must be checked with each provider's own current
"supported countries" page and sales or support team. **Nothing below is verified**; it is background knowledge to guide the
questions, not a recommendation.

1. Confirm which country the selling entity is registered in and which bank account will receive payouts.
2. Ask each candidate, in writing, whether it can onboard that entity and pay out to that bank account.
   Candidates worth asking: a merchant-of-record (it sells on your behalf and handles sales tax or VAT: for example Paddle, Lemon
   Squeezy, FastSpring), a card processor that supports the entity's country, and a local gateway if customers are local.
   Some well-known processors are not available in every country, so do not assume.
3. Check: fees, payout currency and schedule, tax handling, subscription and trial support, refunds, webhook signing, and whether a
   card is required for a trial (Routewise's trial needs none).
4. Pick one, implement `BillingProvider` for it (checkout redirect plus a signed webhook that records a `BillingEvent` with the
   provider's event id, so a retried webhook is applied once), and add its webhook route and tests. Until then plans are granted
   with `routewise:grant-plan`.

## Not built

Online checkout, a webhook receiver, invoices and receipts, proration, dunning (failed-payment handling), a customer portal to
change or cancel a plan, tax handling, and an operator screen (today it is the artisan command). Starter and Growth limits are
placeholders and have not been priced or approved.
