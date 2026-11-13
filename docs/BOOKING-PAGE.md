# Booking page, reminders and no-show recovery

A public page where a customer picks a free time for a visit or call. Off until an admin turns it on.

## Set up (admins and owners)
Settings > Booking page: switch on, name of the visit, a short note, place or video link, length (15 to 120 minutes), earliest booking (1 to 48 hours ahead),
how far ahead (7 to 60 days), visits at the same time (1 to 10), opening hours per weekday. Closed days set for reply timers (holidays) are skipped too.
The page link is `/book/{workspace-slug}` and is shown on the settings page.

## What a customer sees
Free times grouped by day, a short form (name, email, optional phone and note) and a tick box agreeing to be contacted about the booking.
Then a page with their booking and a Cancel button. The same page is linked from every email about the booking.

## What happens when someone books
- The person goes through normal intake (spam and duplicate checks, scoring, routing) from a hidden "Booking page" source.
  A person who already exists is attached to their original lead; a meeting is made for that lead's owner.
- The owner gets an alert. The timeline shows who booked what.
- The customer gets a confirmation email. The record says exactly what happened: sent, recorded (email switched off) or failed. A failed email never undoes the booking.
- An automatic booking email is never counted as a person replying, so the reply clock keeps running.

## Rules that always hold
- A time is offered only inside opening hours, outside closed days, after the notice period and while a place is free (capacity). Rechecked under a lock when booking.
- Refused: spam or held leads, people who asked not to be contacted or were erased, more than 3 open bookings for one person, a time that was just taken.
- Public form protections: hidden robot field, 10 posts a minute per visitor, 60 page views a minute, max lengths, plain-text rendering of everything typed.
- Booking emails count against the same daily email limit as staff emails (lower in a workspace's first day).
- Cancel links are signed and unguessable, work for one meeting only, and only for meetings booked on the page. Other workspaces' meetings cannot be reached.

## Reminders
`bookings:remind` runs every 15 minutes. A customer gets one reminder when the visit is within 24 hours (not for bookings made less than 2 hours ago, whose confirmation is fresh).
Moving a booked visit resets the reminder. When staff move or cancel a booked visit, the customer is emailed. Meetings staff planned by hand are never emailed.

## No-show recovery
Recording a meeting as a no-show plans an email follow-up task for the next day ("Offer a new time"). On the lead page a "Missed meeting" block offers
"Write an email offering a new time": the text, with the booking link, lands in the normal email box. A person reads it and presses Send. Nothing is sent by itself.
A closed lead gets no task. The block shows for 30 days after the missed meeting.

## Not built
Calendar sync (Google/Outlook), SMS or WhatsApp reminders, per-person availability, deposits or payment, rescheduling by the customer (cancel and book again), widget embed.

Tests: `tests/Feature/BookingPageTest.php`.
