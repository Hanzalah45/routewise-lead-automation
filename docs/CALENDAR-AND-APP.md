# My calendar and the phone app

## My calendar (Settings > My calendar, every role)
A private calendar address a person adds once to Google Calendar, Outlook or Apple Calendar ("subscribe from URL"). Their meetings then appear there
and stay up to date by themselves: new, moved and cancelled meetings. It is **read only**; edits made in the calendar app do not come back.

This is a subscription feed, not a two-way sync. A two-way Google or Outlook connection needs an app approved by Google or Microsoft (the owner's account); this feed needs none.

- Address: `/calendar/{48 random characters}.ics`. It is a secret: only a SHA-256 hash is stored, it is shown **once** when made, and "Make a new address" or "Switch it off" stops the old one at once.
- Contents: the meetings the person may open in Routewise (the same visibility rules as the lists), last 7 days and next 90 days, at most 500, cancelled ones marked CANCELLED. Each has the meeting name, the person's name, place, time and a link back to the lead. **No phone numbers or email addresses.**
- Text typed by people is escaped; it cannot add calendar lines.
- Anything wrong (unknown, wrong length, removed member, suspended workspace) answers the same plain 404. Rate limit 120 requests a minute per visitor. Never cached.
- Calendar companies keep a copy of what they read, and refresh on their own schedule (Google can take up to a day). The page says so.

## Phone app (Settings > Phone app)
Routewise is installable: web manifest, icons (also maskable and Apple touch icon), theme colour, shortcuts (Today, Leads, Meetings). Android and desktop Chrome/Edge get an Install button;
iPhone users get the written steps (Share > Add to Home Screen).

The service worker (`public/sw.js`) has one job: when a page cannot be loaded because there is no connection, show `public/offline.html`. It **stores no customer data**
(no pages, lists or API answers), so a lost phone shows nothing and signing out leaves nothing behind. Only the offline page and two icons are kept.
It needs https (or localhost). Production note: serve `sw.js` and `manifest.webmanifest` with `Cache-Control: no-cache` so updates are picked up.

## Not built
Two-way calendar sync, push notifications to the phone, working offline with data.

Tests: `tests/Feature/CalendarFeedAndAppTest.php`. The service worker logic was also run in Node with stubs (the in-app browser cannot register workers).
