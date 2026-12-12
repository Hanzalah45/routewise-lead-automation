<?php

/*
|--------------------------------------------------------------------------
| Languages
|--------------------------------------------------------------------------
| The languages a person can choose, written in their own language, with the writing direction. Text is translated with Laravel's JSON files:
| lang/{code}.json maps the English sentence to its translation, and anything missing falls back to English. Add a language by adding a line
| here and a lang/{code}.json file. See docs/LANGUAGES.md.
*/
return [
    'default' => 'en',
    'cookie' => 'hz_locale',
    'supported' => [
        'en' => ['name' => 'English', 'dir' => 'ltr', 'carbon' => 'en'],
        'ur' => ['name' => 'اردو', 'dir' => 'rtl', 'carbon' => 'ur'],
        'ar' => ['name' => 'العربية', 'dir' => 'rtl', 'carbon' => 'ar'],
        'hi' => ['name' => 'हिन्दी', 'dir' => 'ltr', 'carbon' => 'hi'],
        'es' => ['name' => 'Español', 'dir' => 'ltr', 'carbon' => 'es'],
        'de' => ['name' => 'Deutsch', 'dir' => 'ltr', 'carbon' => 'de'],
        'fr' => ['name' => 'Français', 'dir' => 'ltr', 'carbon' => 'fr'],
        // Partly translated (the core screens); anything missing from lang/et.json shows in English. Built by tools/i18n/make_et.py.
        'et' => ['name' => 'Eesti', 'dir' => 'ltr', 'carbon' => 'et', 'partial' => true],
    ],
];
