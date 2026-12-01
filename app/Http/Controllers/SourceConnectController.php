<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The "Connect" page of one source: the website form (and, as they are built, the ad platforms). Plain words first, the code snippet below. */
class SourceConnectController extends Controller
{
    public function show(LeadSource $source): View
    {
        abort_unless($source->isWebhook(), 404);

        return view('sources.connect', ['source' => $source, 'snippet' => $this->snippet($source)]);
    }

    public function saveForm(Request $request, LeadSource $source): RedirectResponse
    {
        abort_unless($source->isWebhook(), 404);
        $data = $request->validate([
            'form_enabled' => ['nullable', 'boolean'],
            'allowed_origins' => ['nullable', 'string', 'max:1500', function ($attribute, $value, $fail) {
                $lines = collect(preg_split('/[\r\n,]+/', (string) $value) ?: [])->map(fn ($l) => trim($l))->filter();
                if ($lines->count() > 20) {
                    $fail('List at most 20 websites.');
                }
                foreach ($lines as $line) {
                    $host = parse_url(str_contains($line, '://') ? $line : 'https://'.$line, PHP_URL_HOST);
                    if (! $host || ! preg_match('/^[a-z0-9]([a-z0-9\-\.]*[a-z0-9])?\.[a-z]{2,}$|^localhost$/i', $host)) {
                        $fail("\"{$line}\" is not a website address. Write it like www.example.com.");

                        return;
                    }
                }
            }],
            'thanks_message' => ['nullable', 'string', 'max:200'],
        ], ['allowed_origins.max' => __('The list of websites is too long.'), 'thanks_message.max' => __('The thank-you message can be at most 200 characters.')]);

        $enabled = $request->boolean('form_enabled');
        $source->update([
            'form_enabled' => $enabled,
            'allowed_origins' => filled($data['allowed_origins'] ?? null) ? trim($data['allowed_origins']) : null,
            'thanks_message' => filled($data['thanks_message'] ?? null) ? trim($data['thanks_message']) : null,
        ]);
        AuditLog::record('source.form_changed', $request->user(), $source, ['enabled' => $enabled]);

        return redirect()->route('sources.connect', $source)->with('status', $enabled ? __('The website form is on. Copy the code below into your website.') : __('The website form is off. Visitors cannot send messages through it.'));
    }

    /** Saves a Facebook Page's access token after checking it with Facebook, and asks Facebook to send that Page's new leads here. */
    public function saveMeta(Request $request, LeadSource $source, \App\Services\Leads\Meta\MetaGraph $graph): RedirectResponse
    {
        abort_unless($source->isWebhook(), 404);
        abort_if(blank(config('routewise.meta.app_secret')) || blank(config('routewise.meta.verify_token')), 404);
        $data = $request->validate([
            'meta_page_id' => ['required', 'string', 'regex:/^[0-9]{5,30}$/'],
            'meta_token' => ['required', 'string', 'min:20', 'max:1000'],
        ], [
            'meta_page_id.required' => __('Enter the number of your Facebook Page.'), 'meta_page_id.regex' => __('The Page number is only digits, for example 112233445566.'),
            'meta_token.required' => __('Paste the access token for the Page.'), 'meta_token.min' => __('That access token looks too short. Copy the whole token.'),
        ]);

        $taken = LeadSource::withoutGlobalScope('workspace')->where('meta_page_id', $data['meta_page_id'])->where('id', '!=', $source->id)->exists();
        if ($taken) {
            return back()->withInput($request->except('meta_token'))->withErrors(['meta_page_id' => 'This Page is already connected to another account. Disconnect it there first.']);
        }

        try {
            $name = $graph->page($data['meta_page_id'], $data['meta_token']);
            $graph->subscribe($data['meta_page_id'], $data['meta_token']);
        } catch (\App\Services\Leads\Meta\MetaGraphException $e) {
            return back()->withInput($request->except('meta_token'))->withErrors(['meta_token' => $e->getMessage()]);
        }

        $source->meta_page_id = $data['meta_page_id'];
        $source->setMetaToken($data['meta_token']);
        $source->last_failed_at = null;
        $source->save();
        AuditLog::record('source.meta_connected', $request->user(), $source, ['page' => $data['meta_page_id']]);

        return redirect()->route('sources.connect', $source)->with('status', __('Connected to the Facebook Page ":name". New leads from its lead forms will arrive here.', ['name' => $name]));
    }

    public function disconnectMeta(Request $request, LeadSource $source): RedirectResponse
    {
        abort_unless($source->isWebhook(), 404);
        $source->meta_page_id = null;
        $source->setMetaToken(null);
        $source->save();
        AuditLog::record('source.meta_disconnected', $request->user(), $source);

        return redirect()->route('sources.connect', $source)->with('status', __('Facebook is disconnected. Leads from its forms no longer arrive here.'));
    }

    /** Sends a real test through the public form address, so the whole path (guard, lead, routing) is exercised. */
    public function testForm(Request $request, LeadSource $source): RedirectResponse
    {
        abort_unless($source->isWebhook() && $source->form_enabled, 404);
        $stamp = Str::lower(Str::random(5));
        $original = app('request');
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($host = $source->allowedHosts()[0] ?? null) {
            $headers['HTTP_ORIGIN'] = 'https://'.$host;   // look like the owner's own website, or the allowed-websites list would refuse the test
        }
        $response = app(\Illuminate\Contracts\Http\Kernel::class)->handle(\Illuminate\Http\Request::create(
            $source->formUrl(), 'POST', [], [], [], $headers,
            json_encode(['name' => 'Test Visitor', 'email' => "test.visitor+{$stamp}@routewise-demo.example", 'phone' => '+1 415 555 0100', 'message' => 'Test message from the HizFlow form check. Please ignore.', 'consent' => true, 'utm_source' => 'form-test', 'page_url' => 'https://example.test/contact'])
        ));
        app()->instance('request', $original);

        $json = json_decode($response->getContent(), true) ?? [];
        if (in_array($response->getStatusCode(), [200, 201], true)) {
            $lead = Lead::where('email', "test.visitor+{$stamp}@routewise-demo.example")->latest('id')->first();

            return $lead
                ? redirect()->route('leads.show', $lead)->with('status', __('The form works. This test message arrived as a lead.'))
                : redirect()->route('sources.connect', $source)->with('status', __('The form answered, but no lead was created.'));
        }

        return redirect()->route('sources.connect', $source)->with('error', __('The form did not accept the test: :reason Nothing was saved.', ['reason' => $json['message'] ?? __('unknown reason')]));
    }

    /** The code a web person pastes into the website. It works without scripts; the small script only adds the ad and page details. */
    private function snippet(LeadSource $source): string
    {
        $action = $source->formUrl();

        return <<<HTML
<form action="{$action}" method="post">
  <label>Name <input name="name" required></label>
  <label>Email <input name="email" type="email"></label>
  <label>Phone <input name="phone" type="tel"></label>
  <label>How can we help? <textarea name="message"></textarea></label>
  <label><input name="consent" type="checkbox" value="1" required> I agree to be contacted about my enquiry.</label>
  <!-- Keep this hidden field empty. Only robots fill it in. -->
  <input name="_gotcha" type="text" tabindex="-1" autocomplete="off" style="position:absolute;width:0;height:0;opacity:0;overflow:hidden" aria-hidden="true">
  <!-- Optional: where to send the visitor afterwards (must be a website you listed) -->
  <!-- <input type="hidden" name="_next" value="https://your-website.com/thank-you"> -->
  <button type="submit">Send</button>
</form>
<script>
  // Optional: remembers which ad and page the visitor came from.
  (function () {
    var f = document.currentScript.previousElementSibling, p = new URLSearchParams(location.search);
    ['utm_source','utm_medium','utm_campaign','utm_term','utm_content','gclid','fbclid'].forEach(function (k) {
      if (p.get(k)) { var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = p.get(k); f.appendChild(i); }
    });
    [['page_url', location.href], ['referrer', document.referrer]].forEach(function (a) {
      if (a[1]) { var i = document.createElement('input'); i.type = 'hidden'; i.name = a[0]; i.value = a[1]; f.appendChild(i); }
    });
  })();
</script>
HTML;
    }
}
