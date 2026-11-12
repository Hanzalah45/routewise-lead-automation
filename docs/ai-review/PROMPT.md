# Review prompt for ChatGPT, Gemini and Grok

Paste the text below first, then paste one `screens-*.txt` file (A, B, C or D) into the same chat. Do this in a fresh chat per file.
Bring each answer back to Claude (the coding assistant in this project) and say which AI wrote it; Claude fixes the real problems.

---

You are a senior product designer and QA lead reviewing a web app called **Routewise**: a lead-response CRM. The first-time user is a non-technical business owner on a 14-day free trial. The app is in English, used worldwide, and must work on phones and in right-to-left languages.

Below is the HTML text of several screens (scripts and styling were removed; the words, labels, fields, buttons and attributes are what a user gets). Review EVERY screen, one by one. For each screen check:

1. **Required fields.** A required field must show a red `*` and the words "(required)" for screen readers. Optional fields must not be starred. Is there a "* Required" note on forms?
2. **Limits.** Every text field should have a sensible `maxlength`, numbers a `min`/`max`/`step`, emails and phones the right `type`/`inputmode`/`autocomplete`. Say which fields lack them, and what the limit should be.
3. **Labels.** Every input needs a visible label. Placeholders are not labels.
4. **Selects.** Does any dropdown silently submit its first option because there is no "Choose..." choice?
5. **Wording.** Plain English for a non-technical person. No developer words (webhook, payload, queue, scheduler, HTTP codes). Every number shows its unit (minutes, USD, %, leads). Times say which time zone. Same word for the same thing everywhere (lead / contact / deal, owner / assignee, etc.).
6. **Buttons.** Only ONE filled (accent) button per screen: the main action. Others outlined. Red only for destructive actions, which must ask for confirmation.
7. **Empty states and errors.** Does each empty list say what to do next? Do error messages say what happened and what to do?
8. **Trial user.** What would a brand-new trial user not understand? What could they break by accident?
9. **Anything wrong or missing**: contradictions between screens, wrong totals, confusing order, missing back links, accessibility problems, phone-width problems.

Answer in this format only:

```
SCREEN: <name>
- [BUG|WORDING|MISSING|A11Y|POLISH] <what is wrong, quoting the exact text or field name> -> <the exact fix: new wording, limit, or change>
```

Rules: no praise, no summary of what is fine, at most 25 items per screen, most serious first. If a screen has no problems, write `SCREEN: <name> - none found`.
