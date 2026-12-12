<?php

namespace App\Providers;

use App\Models\Lead;
use App\Models\User;
use App\Services\Crm\CrmClient;
use App\Services\Crm\CrmGateway;
use App\Services\Crm\CrmTransport;
use App\Services\Messaging\MessageChannel;
use App\Services\Messaging\SimulatedChannel;
use App\Services\Messaging\WhatsAppCloudChannel;
use App\Services\Crm\HttpTransport;
use App\Services\Crm\InProcessMockTransport;
use App\Services\MockCrm\MockCrmApi;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Support\CurrentWorkspace::class);
        $this->app->singleton(\App\Support\RecordVisibility::class);
        $this->app->singleton(\App\Support\Access::class);

        $this->app->bind(CrmGateway::class, fn () => \App\Services\Crm\CrmConnection::gateway());   // this workspace's own CRM, else the Mock CRM

        // Messages are only recorded unless the WhatsApp Cloud API is configured (never in the public demo).
        $this->app->bind(MessageChannel::class, function () {
            // Messages are only recorded unless THIS workspace connected its own WhatsApp Business account (never in the public demo).
            if (config('hizflow.messaging.driver') !== 'cloud' || config('hizflow.public_demo') || ! \App\Services\Messaging\WhatsAppConnection::isConnected()) {
                return new SimulatedChannel();
            }
            $template = \App\Services\Messaging\WhatsAppConnection::template();

            return new WhatsAppCloudChannel(
                \App\Services\Messaging\WhatsAppConnection::token(), \App\Services\Messaging\WhatsAppConnection::phoneNumberId(),
                config('hizflow.messaging.whatsapp.api_url'), $template['name'] ?? null, $template['language'] ?? 'en',
            );
        });

        // Real HTTP when HIZFLOW_CRM_URL is set; otherwise the bundled Mock CRM is called in-process.
        $this->app->bind(CrmTransport::class, function ($app) {
            $url = config('hizflow.crm.base_url');
            $token = (string) config('hizflow.crm.token');

            return $url ? new HttpTransport($url, $token) : new InProcessMockTransport($app->make(MockCrmApi::class), $token);
        });
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        \Illuminate\Support\Facades\Validator::resolver(fn ($translator, $data, $rules, $messages, $attributes) => new \App\Support\Validation\SafeValidator($translator, $data, $rules, $messages, $attributes));

        // In production every link the app builds (password reset, invitation, verification, billing return) uses the configured address,
        // never whatever Host or X-Forwarded-Host header a request happened to carry.
        if (app()->environment('production') && filled(config('app.url'))) {
            \Illuminate\Support\Facades\URL::forceRootUrl(config('app.url'));
            if (str_starts_with((string) config('app.url'), 'https://')) {
                \Illuminate\Support\Facades\URL::forceScheme('https');
            }
        }

        // Plain-English wording for the validation messages people meet most (the framework defaults read like code).
        app('translator')->addLines([
            'validation.required' => __(':Attribute is required.'),
            'validation.email' => __('Enter a valid email address, such as name@company.com.'),
            'validation.confirmed' => __('The two entries for :attribute do not match.'),
            'validation.unique' => __('There is already a record with this :attribute.'),
            'validation.exists' => __('That :attribute was not found. Choose one from the list.'),
            'validation.in' => __('Choose one of the listed options for :attribute.'),
            'validation.string' => __(':Attribute must be text.'),
            'validation.numeric' => __(':Attribute must be a number.'),
            'validation.integer' => __(':Attribute must be a whole number.'),
            'validation.date' => __('Enter a valid date for :attribute.'),
            'validation.url' => 'Enter a full web address for :attribute, starting with https://',
            'validation.accepted' => 'Please accept :attribute to continue.',
            'validation.min.string' => __(':Attribute needs at least :min characters.'),
            'validation.max.string' => __(':Attribute can be at most :max characters.'),
            'validation.min.numeric' => __(':Attribute must be at least :min.'),
            'validation.max.numeric' => __(':Attribute can be at most :max.'),
            'validation.between.numeric' => __(':Attribute must be between :min and :max.'),
            'validation.password.letters' => ':Attribute needs at least one letter.',
            'validation.password.numbers' => ':Attribute needs at least one number.',
            'validation.password.mixed' => ':Attribute needs an upper-case and a lower-case letter.',
            'validation.password.symbols' => ':Attribute needs at least one symbol.',
            'validation.max.array' => __('Choose at most :max items for :attribute.'),
        ], 'en');

        Gate::define('manage', fn (User $user) => $user->isAdmin());                       // owner or admin
        Gate::define('act', fn (User $user) => $user->canAct());                            // member and above; viewers are read-only
        Gate::define('own', fn (User $user) => $user->roleIn() === 'owner');
        Gate::define('review', fn (User $user) => \App\Support\Permissions::allows($user, 'review'));   // managers, admins and owners review calls and place unmatched ones
        Gate::define('export', fn (User $user) => \App\Support\Permissions::allows($user, 'export'));   // managers, admins and owners may take records out                // owners only

        // The red number on "Today" in the new menu: leads still waiting for a first reply whose deadline has passed. Same on every page, never filtered.
        // Counted at most once every 15 seconds per person: it runs on every page, and on a workspace with a very large lead table that scan is the slowest part of a page.
        View::composer('layouts.shell', fn ($view) => $view->with('navMentions', auth()->check() && app(\App\Support\CurrentWorkspace::class)->get() ? \App\Models\Mention::for(auth()->user())->unread()->count() : 0));
        View::composer('layouts.shell', fn ($view) => $view->with('navOverdue', auth()->check()
            ? \Illuminate\Support\Facades\Cache::remember('nav-overdue:'.auth()->id().':'.(app(\App\Support\CurrentWorkspace::class)->get()?->id ?? 0), app()->environment('testing') ? 0 : 15, fn () => Lead::visible()->whereNull('first_response_at')->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD])
                ->where(fn ($q) => $q->where('first_response_due_at', '<', now())->orWhere(fn ($x) => $x->whereNull('first_response_due_at')->where('escalation_level', '>=', 2)))->count())
            : 0));

        // REST API: counted per token (the token is already known, ApiAuthenticate runs first), else per address.
        RateLimiter::for('api-v1', fn (Request $request) => Limit::perMinute(120)->by('api|'.($request->attributes->get('api_token')?->id ?? $request->ip())));

        RateLimiter::for('webhooks', function (Request $request) {
            $perMinute = (int) config('hizflow.webhook_rate_limit_per_minute');
            $tenantKey = $request->route('source') ?? $request->route('slug') ?? $request->route('key');
            if ($tenantKey !== null) {
                return Limit::perMinute($perMinute)->by($tenantKey.'|'.$request->ip());
            }

            // Provider-wide endpoints (Meta lead ads, WhatsApp, Stripe) name no customer in the address: one sender (Meta, Stripe) delivers every customer's events from the same few
            // addresses, so a small shared bucket would drop real leads of unrelated businesses. Their requests are signed, so a much larger ceiling is safe.
            return Limit::perMinute($perMinute * 25)->by('provider|'.($request->route()?->getName() ?? 'unknown').'|'.$request->ip());
        });

        // A public form: one visitor may send a few messages a minute, and one form is capped overall so a flood cannot fill a workspace.
        RateLimiter::for('form', fn (Request $request) => [
            Limit::perMinute(6)->by('form-ip|'.($request->route('slug') ?? 'unknown').'|'.$request->ip()),
            Limit::perMinute(120)->by('form-all|'.($request->route('slug') ?? 'unknown')),
        ]);
    }
}
