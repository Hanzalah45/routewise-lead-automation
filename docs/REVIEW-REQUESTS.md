# Review requests

Ask a happy customer for a Google review in one press. A person always reads and sends the message.

## Set up (admins and owners)
Settings > Reviews. Paste your review link (must start with `https://`) and, if you want, change the wording.
Wording fields: `{first_name}` (or "there"), `{my_name}`, `{business}`, `{link}`. It must contain `{link}`. Unknown names in curly brackets are refused.
Clearing both fields removes the link; nobody can then send a request.

## Use (anyone who can work leads)
On a lead closed as "Became a customer", the Review block offers "Write it as an email" or "Write it for WhatsApp".
The text lands in the normal message box with the customer's name filled in. Nothing is sent until the person presses Send.

## Rules
- Only people who agreed to be contacted, with a usable email (or WhatsApp number), can be asked. Erased people are never asked.
- "Asked" is recorded only when the message really went out: a message that was only recorded (no mail service) or simulated does not count.
- The same customer is not offered a request again for 30 days. The lead page shows when they were last asked.
- Viewers cannot draft. Other workspaces cannot see or use the link.
- Link must be https, a real host, no spaces or quotes, no user:password part, at most 300 characters.

## Not built
Automatic asking, tracking whether a review was left, replying to reviews.

Tests: `tests/Feature/ReviewRequestsTest.php`.
