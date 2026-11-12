# Automatic logging of WhatsApp and email (module #3, 13 Nov 2026)

What is saved on a lead without anyone typing, and what is not.

| What happened | Saved automatically | How it shows |
|---|---|---|
| Customer writes on WhatsApp | yes (WhatsApp webhook; unknown numbers go to the Unmatched queue) | "{Name} wrote · WhatsApp" |
| Customer replies by email | yes (inbound email address; an address that is not exactly one open lead goes to the Unmatched queue) | "{Name} wrote · Email" |
| The automatic first reply | yes | "Automatic reply · WhatsApp · …", never counted as first contact |
| A person messages from Routewise (WhatsApp or email) | yes, and it counts as first contact | "{Person} · WhatsApp · Sent / Delivered / Read" |
| A person emails from their own mailbox, copied (BCC) to the Routewise address | yes, new in this module, and the first one counts as first contact | "{Person} · Email · Handed to the mail service (not proof it arrived)" |
| A call on Zoom Phone | yes (earlier module) | in the lead's calls |
| A person messages a customer from their own phone's WhatsApp | NO, WhatsApp does not let Routewise see it | use "I already contacted them" on the lead |

## The words on every message
Who: the customer, "Automatic reply", or the person. State: **Not sent** (with WhatsApp's or the mail service's reason), **Recorded only** (nothing left Routewise:
practice mode, or email sending is switched off), **Sent** (handed over, not proof it arrived), **Delivered**, **Read by the customer** (the last two come from
WhatsApp itself). A message that did not go out shows in red in the timeline and the inbox, never as a green "sent" bubble.

## Emails a team member sends from their own mailbox
The mail service that feeds the inbound address must pass on mail sent to one of your own addresses (for example log@yourcompany.com), including the `to`
and `cc` fields. When `from` is a team member or lead owner of the workspace, the mail is a message TO the customer:
- each recipient that is exactly one open lead gets it on their timeline; a recipient matching two leads, or a spam or duplicate lead, is left alone;
- recipients who are not leads are ignored and nothing is parked in the Unmatched queue;
- the first such email is first contact; later ones never move it, and a lead that already had first contact by phone keeps that;
- the same copy twice is stored once (the message id plus the lead id).
Caveat: Routewise trusts the "from" of a post that carries the right signature. The mail service should check the sender (SPF or DKIM) before it passes mail on.

## Layout fix found by QA
In the Inbox, an open conversation was squeezed into a narrow strip beside the list at window widths between a phone and a large desktop. Below the wide
layout an open conversation now takes the full width with a back arrow; the two panes show together only on wide screens.

## Not built (honest limits)
WhatsApp from a person's own phone, WhatsApp media and voice notes (only plain text is stored), AI summaries (deliberately later, after logging is trusted),
and email threading beyond matching the sender to one open lead.
