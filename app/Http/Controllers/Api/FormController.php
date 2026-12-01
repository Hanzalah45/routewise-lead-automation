<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use App\Services\Billing\Entitlements;
use App\Services\Crm\CrmSyncService;
use App\Services\Leads\Attribution;
use App\Services\Leads\LeadPipeline;
use App\Support\CurrentWorkspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * The public website form: POST /api/v1/forms/{slug}.
 * Anyone on the internet can call it, so it is guarded differently from the signed webhook: an optional list of allowed websites,
 * a hidden trap field that only robots fill in, a small body, and a rate limit. The visitor never sees an internal reason; they see
 * a plain message. A browser form post is answered with a redirect, a script (fetch) gets JSON.
 */
class FormController extends Controller
{
    private const FIELDS = ['name', 'first_name', 'last_name', 'email', 'phone', 'company', 'message', 'country', 'job_title', 'consent'];

    public function preflight(Request $request, string $slug): Response
    {
        $src = $this->find($slug);
        $headers = $src ? $this->cors($src, $request) : [];

        return response('', 204, $headers);
    }

    public function submit(Request $request, string $slug, LeadPipeline $pipeline, CrmSyncService $crm): JsonResponse|RedirectResponse|Response
    {
        $src = $this->find($slug);
        if (! $src) {
            return $this->answer($request, null, false, 404, 'This form is not available.');
        }

        return app(CurrentWorkspace::class)->runAs($src->workspace, fn () => $this->receive($request, $src, $pipeline, $crm));
    }

    public function thanks(string $slug): Response
    {
        $src = $this->find($slug);

        return response()->view('forms.result', ['ok' => true, 'message' => $src?->thanks_message ?: 'Thank you. We have your message and will reply soon.'])->withHeaders(['X-Robots-Tag' => 'noindex']);
    }

    private function find(string $slug): ?LeadSource
    {
        return LeadSource::withoutGlobalScope('workspace')->with('workspace')->where('slug', $slug)->where('form_enabled', true)->first();
    }

    private function receive(Request $request, LeadSource $src, LeadPipeline $pipeline, CrmSyncService $crm): JsonResponse|RedirectResponse|Response
    {
        $log = fn (string $outcome, int $status, ?Lead $lead = null, ?string $error = null) => WebhookDelivery::create([
            'lead_source_id' => $src->id, 'source_slug' => mb_substr($src->slug, 0, 80), 'ip' => $request->ip(),
            'outcome' => 'form_'.$outcome, 'http_status' => $status, 'lead_id' => $lead?->id,
            'payload_sha256' => hash('sha256', $request->getContent()), 'payload_bytes' => strlen($request->getContent()), 'error' => $error,
        ]);
        $sorry = 'We could not take your message just now. Please try again in a little while, or contact the business directly.';

        if (! $src->workspace->isActive() || ! $src->active) {
            $log('paused', 403);

            return $this->answer($request, $src, false, 403, $sorry);
        }
        if (! $src->originAllowed($request->headers->get('Origin'), $request->headers->get('Referer'))) {
            $log('wrong_site', 403, null, 'Posted from a website that is not on the allowed list');   // a quiet notice only: any stranger can post from a wrong site

            return $this->answer($request, $src, false, 403, $sorry);
        }
        if (strlen($request->getContent()) > 20000) {
            $log('too_large', 413);

            return $this->answer($request, $src, false, 413, 'The message is too long.');
        }
        if (app(CurrentWorkspace::class)->get()?->isReadOnly() || ! app(Entitlements::class)->canAdd('leads_per_month')) {
            $log('plan_limit', 402, null, 'Trial ended or monthly lead limit reached');
            $src->forceFill(['last_failed_at' => now()])->save();

            return $this->answer($request, $src, false, 402, $sorry);
        }

        $payload = collect($request->all())->only([...self::FIELDS, '_gotcha', ...array_keys(Attribution::FIELDS), 'attribution'])->all();
        foreach ($payload as $key => $value) {
            if (is_array($value) && $key !== 'attribution') {
                unset($payload[$key]);   // a field sent as a list is not a form field
            }
        }

        $validator = Validator::make($payload, [
            'email' => ['nullable', 'string', 'max:254', 'email:rfc', 'regex:/@[^@\s]+\.[^@\s.]{2,}$/'],   // a person typing "name@gmail" has forgotten the ".com"
            'phone' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:80'], 'last_name' => ['nullable', 'string', 'max:80'],
            'name' => ['nullable', 'string', 'max:160'], 'company' => ['nullable', 'string', 'max:160'],
            'job_title' => ['nullable', 'string', 'max:160'], 'country' => ['nullable', 'string', 'max:60'],
            'message' => ['nullable', 'string', 'max:5000'],
        ], [
            'email.email' => __('Please enter a valid email address.'),
            'email.regex' => __('Please check your email address. It should look like name@example.com.'),
            '*.max' => 'One of the fields is too long.',
        ]);
        $validator->after(function ($v) use ($payload) {
            if (blank($payload['email'] ?? null) && blank($payload['phone'] ?? null)) {
                $v->errors()->add('email', 'Please give an email address or a phone number so we can reply.');
            }
        });
        if ($validator->fails()) {
            $log('invalid', 422, null, collect($validator->errors()->keys())->implode(', '));

            return $this->answer($request, $src, false, 422, $validator->errors()->first(), $validator->errors()->toArray());
        }

        try {
            $lead = $pipeline->ingest($src, $payload);
        } catch (UniqueConstraintViolationException) {
            $log('duplicate', 200);

            return $this->answer($request, $src, true, 200, $src->thanks_message ?: 'Thank you. We have your message and will reply soon.');
        }
        if ($lead->status === Lead::STATUS_ROUTED) {
            $lead = $crm->sync($lead);
        }
        $src->forceFill(['last_used_at' => now()])->save();
        $log('accepted', 201, $lead);

        // A robot that filled the trap field is told it worked, so it does not try something else. The lead is kept as spam.
        return $this->answer($request, $src, true, 201, $src->thanks_message ?: 'Thank you. We have your message and will reply soon.');
    }

    /** @param  array<string,mixed>  $errors */
    private function answer(Request $request, ?LeadSource $src, bool $ok, int $status, string $message, array $errors = []): JsonResponse|RedirectResponse|Response
    {
        $headers = $src ? $this->cors($src, $request) : [];

        if ($request->expectsJson() || $request->isJson() || $request->headers->get('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json(['ok' => $ok, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $status, $headers);
        }

        // A normal browser form post: send the person on to the site's own thank-you page when it is on an allowed site, else to ours.
        $next = (string) $request->input('_next', '');
        if ($ok && $src && $next !== '' && $this->nextAllowed($src, $next)) {
            return redirect()->away($next, 303, $headers);
        }
        if ($ok && $src) {
            return redirect()->route('forms.thanks', $src->slug, 303)->withHeaders($headers);
        }

        $referer = (string) $request->headers->get('Referer');
        $back = in_array(parse_url($referer, PHP_URL_SCHEME), ['http', 'https'], true) ? $referer : null;   // only a real web address, never a script

        return response()->view('forms.result', ['ok' => false, 'message' => $message, 'back' => $back], $status)->withHeaders($headers + ['X-Robots-Tag' => 'noindex']);
    }

    /** The "after sending, go to" address must be on a website the owner listed; with no list, only the site the form was posted from. */
    private function nextAllowed(LeadSource $src, string $next): bool
    {
        $host = parse_url($next, PHP_URL_HOST);
        if (! $host || ! in_array(parse_url($next, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return false;
        }
        $host = preg_replace('/^www\./', '', mb_strtolower($host));
        $allowed = $src->allowedHosts();
        if ($allowed !== []) {
            return in_array($host, $allowed, true);
        }
        $from = parse_url((string) (request()->headers->get('Origin') ?: request()->headers->get('Referer')), PHP_URL_HOST);

        return $from && preg_replace('/^www\./', '', mb_strtolower($from)) === $host;
    }

    /** @return array<string,string> */
    private function cors(LeadSource $src, Request $request): array
    {
        $origin = $request->headers->get('Origin');
        if (! $origin || ! $src->originAllowed($origin, null)) {
            return [];
        }

        return ['Access-Control-Allow-Origin' => $origin, 'Access-Control-Allow-Methods' => 'POST, OPTIONS', 'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With', 'Access-Control-Max-Age' => '600', 'Vary' => 'Origin'];
    }
}
