# Super admin

The platform operator's area at `/superadmin`.

## Who gets in

Only accounts made super admin **on the server**. No screen and no API can do it.

```bash
php artisan routewise:superadmin you@company.com          # give
php artisan routewise:superadmin you@company.com --revoke  # take away (their super admin API tokens are revoked)
php artisan routewise:superadmin --list
php artisan db:seed --class=SuperAdminSeeder              # developer's machine only: superadmin@admin.com (password in the seeder)
```

The person signs up (or already has an account) first. Everyone else gets "404 Not found". On any server other than a local or test one, a super admin must have **two-factor sign-in** switched on (`ROUTEWISE_SUPERADMIN_2FA`, default on).

Locally, with the demo data:

```bash
php artisan routewise:superadmin admin@routewise.test
```

## What it shows

- **Overview:** companies, active and suspended, people, enquiries received (counts), companies by plan.
- **Companies:** search by company, person or email; owners and admins; plan; people; number of enquiries; last enquiry; status.
- **One company:** every member with role and two-factor state, plan usage against limits, plan and suspension history.
- **Admins:** every owner and admin across all companies, with last sign-in.
- **API tokens:** for `/api/v1/admin` (see `docs/API.md`).

## What it can do

| Action | Effect |
|---|---|
| Give a plan (Starter, Growth) for N days | Takes effect at once and ends by itself. Same as `routewise:grant-plan`. |
| Suspend (needs a reason) | Members see "This workspace is suspended"; its API tokens and public forms stop. **Nothing is deleted.** The reason is written to the company's audit log. |
| Reactivate | Everything works again. |

## What it deliberately cannot do

It never shows a company's leads, contacts, messages, notes, calls or files, and it cannot sign in as a customer. The website and privacy policy promise that each business's data is kept apart. If support ever needs to look inside a company, that should be built as a separate feature with the owner's explicit permission and an audit trail.
