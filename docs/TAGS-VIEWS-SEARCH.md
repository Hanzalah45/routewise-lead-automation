# Tags, saved views and the search box

Three small things every CRM buyer expects, built to stay simple. Plain words for clients: **Tags** ("put a label on a lead"), **Views** ("save a set of filters and open it in one click"), **Search** ("find anyone from one box").

## Tags (on leads)
- On a lead: a "Tags" block with the lead's tags, an × to take one off, and a box to add one (existing tags are suggested). Anyone who can work the lead may do it. Viewers see tags, cannot change them.
- A tag is 1 to 30 letters, numbers or simple signs (space - _ & . + # /). "VIP" and "vip" are one tag. A lead holds up to 10; a workspace up to 100. Every add and remove is written to the lead's history with who did it.
- **Settings > Tags**: every tag with how many leads carry it; rename (changes it on every lead) or delete (only takes the label off, the leads stay).
- On the **Leads** list: each row shows its first tags, and a **Tag** filter appears once a tag exists. A tag that does not exist matches nothing (the list never quietly shows everything).
- Tags are not personal data. A privacy erase leaves them on the anonymised lead.
- Not built: tags on contacts, companies and deals; tag colours; automatic tagging.

## Saved views (Leads list)
- Set filters, then **Save this view** (shown when the filters are not already a saved view). A view is a name plus the filters: search, status, score band, temperature, owner, source, reply status, tag, and the new **Received** filter (today, last 7 days, last 30 days, counted in the workspace's days).
- Views are shared by the workspace and shown as chips above the filters; the one that matches the screen is highlighted. **Edit views** deletes them. Anyone who can work leads may save and delete. Up to 30.
- Fixed dates are not saved: a view called "This week" must not freeze last week. Use **Received** instead.
- The export button on the list uses the same filters, so "Export" after opening a view exports exactly that view.

## Search (one box)
- A **Search everything** box at the top of the side menu (and at the top of every page on a phone) opens `/search?q=`.
- Looks in leads (name, email, company, job title, phone), contacts, companies (name, domain), deals (name) and tags. Phone numbers match however they were typed once there are 6 or more digits (`+1 (415) 555-0123`, `4155550123`). Several words must all appear. At least 2 characters. `%` and `_` are ordinary characters.
- Each section shows the first 8 and says how many there are in all, with a link to the full list.
- Results follow the same "who may see this" rule as the lists (a member who only sees their own leads only finds their own).

## Also fixed on the way
- A **closed** lead no longer shows "Reply due in N minutes" in the Leads list.
- The confirm box for deleting is a centred card with a dimmed background on every screen size.

## Tests
`tests/Feature/TagsViewsSearchTest.php` (16 tests): tag rules and limits, case-insensitive uniqueness, history lines, viewers, other workspaces, filter by tag, rename and delete, view saving and the keys it keeps, limits, shared and workspace-separate views, the Received filter, search across record types and phone formats, odd input, paging of results, visibility, and the box on every page.
