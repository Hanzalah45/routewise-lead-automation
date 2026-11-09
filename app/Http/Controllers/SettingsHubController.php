<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Settings, as the one place everything else lives. The menu has six items; every older screen is still here, grouped by what a person is
 * trying to do. What a role may not open is not shown.
 */
class SettingsHubController extends Controller
{
    public function __invoke(): View
    {
        $user = auth()->user();

        return view('settings-hub', ['manage' => $user->can('manage'), 'review' => $user->can('review')]);
    }
}
