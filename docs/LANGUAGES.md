# Languages

HizFlow can be shown in **English, Urdu (اردو), Arabic (العربية), Hindi (हिन्दी), Spanish, German and French**, and **Estonian (Eesti)** in part. Urdu and Arabic are written right to left and the page turns around by itself.

## For a person using it
- **Website:** the language button is in the top menu, next to the light/dark button.
- **App:** the language button is in the left menu, above your name.
- The choice is kept in this browser, and on your account when you are signed in. With no choice made, the page uses the language of the browser when we offer it, otherwise English.
- Dates and "5 minutes ago" are shown in the chosen language too.

## What is translated today (phase 1, 1 Dec 2026)
About 570 pieces of text: the left menu, sign-in and sign-up, the Today screen, the Leads list, the lead page and its blocks (notes, tags, files, follow-ups, meetings, e-mail box), the Pipeline and Inbox screens, the dashboard, the first-run set-up, the error pages, the language-neutral buttons used everywhere, and on the website the menu, footer, home page, pricing and the closing banner.

**Not translated yet:** most Settings pages, reports, the long website pages (Platform, Solutions, Security, About, legal pages, articles), the text of e-mails the product sends, messages shown after saving ("Note saved."), the reason lines written on a lead's history, and validation messages. These stay in English until their batch is done: nothing breaks, a page can simply be partly English.

## Estonian (partial)
`lang/et.json` covers about 300 of the most common words and phrases (menu, buttons, lists, sign-in, privacy requests). Everything else shows in English until its translation is added. It is generated from `tools/i18n/make_et.py` (edit the dictionary there, run `python3 tools/i18n/make_et.py`) and has not been reviewed by a native speaker. `LanguagesTest` checks that every Estonian entry belongs to a real string and keeps its placeholders; unlike the other languages it does not require full coverage. Remove `'partial' => true` from `config/locales.php` only when `et.json` covers every key.

## Honest limits
- The translations were written by an AI translator following a fixed word list per language. They have **not** been read by a native speaker. Legal pages must not be translated until a lawyer has approved the English first.
- Sentences made of pieces (a heading with a grey second half, a sentence with a bold word inside) are translated piece by piece, so word order can look slightly odd in some languages.
- Urdu is shown with the system's Nastaliq or Naskh font if it has one; the fonts of the product do not contain Arabic-script or Devanagari letters.

## For a developer
- Text is wrapped as `{{ __('English sentence') }}`. The translations live in `lang/{code}.json`, keyed by the English sentence; a missing one falls back to English. `lang/_source.json` is the list of every English sentence that is meant to be translated.
- Chosen by `App\Http\Middleware\SetLocale`: signed-in person's `users.locale`, then the `hz_locale` cookie, then `Accept-Language`, then English. Directions and language names are in `config/locales.php`.
- Wrap more views with the tool, then translate the new sentences:
  ```
  python tools/i18n/wrap.py dry   site/pages/platform "settings/**"     # shows what it would change
  python tools/i18n/wrap.py apply site/pages/platform "settings/**"     # rewrites the views and adds the sentences to lang/_source.json
  ```
  It only wraps text that is a whole element on its own (a button, a heading, a list item) and the `placeholder`, `aria-label`, `title` and `alt` attributes. Text mixed with markup is left alone on purpose and has to be done by hand, with placeholders: `__('Closed :count leads', ['count' => $n])`.
- Add a language: one line in `config/locales.php`, one `lang/xx.json` with all the keys of `_source.json`, the font stack in `resources/css/site-i18n.scss` and `shell.css` if it needs one. `tests/Feature/LanguagesTest.php` fails if a file misses a key, changes a number, a `:placeholder` or a brand name, or contains markup.
