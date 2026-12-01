<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Connector;
use App\Models\ConnectorDelivery;
use App\Models\Lead;
use App\Services\Connectors\ConnectorPush;
use App\Services\Connectors\SafeUrl;
use App\Services\Crm\CrmException;
use App\Support\Paging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Settings > Your other tools (admins and owners): copy every saved lead to the client's own HubSpot, Pipedrive or a web address (Zapier, Make, Google Sheet).
 * HizFlow stays the place where leads are answered; these tools only receive a copy. Details are encrypted and never shown again once saved.
 */
class ConnectorController extends Controller
{
    private const BACKFILL_MAX = 500;

    public function index(): View
    {
        $connectors = Connector::orderBy('name')->get();
        $counts = ConnectorDelivery::selectRaw('connector_id, status, count(*) as n')->groupBy('connector_id', 'status')->get()->groupBy('connector_id');

        return view('connectors.index', ['connectors' => $connectors, 'counts' => $counts, 'kinds' => Connector::KINDS, 'full' => $connectors->count() >= Connector::MAX_PER_WORKSPACE]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $kind = (string) $request->query('kind');
        if (! array_key_exists($kind, Connector::KINDS)) {
            return redirect()->route('connectors.index');
        }

        return view('connectors.form', ['connector' => null, 'kind' => $kind, 'kinds' => Connector::KINDS]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (Connector::count() >= Connector::MAX_PER_WORKSPACE) {
            return redirect()->route('connectors.index')->with('error', __('You can connect up to :max_per_workspace tools. Remove one first.', ['max_per_workspace' => Connector::MAX_PER_WORKSPACE]));
        }
        $kind = $request->validate(['kind' => ['required', Rule::in(array_keys(Connector::KINDS))]])['kind'];
        $data = $this->validated($request, $kind, true);

        $c = new Connector(['kind' => $kind, 'name' => $data['name'], 'active' => true, 'created_by' => $request->user()->id]);
        $secrets = $kind === 'webhook' ? ['url' => $data['url'], 'secret' => 'rws_'.Str::random(40)] : ['token' => $data['token']];
        $c->setSecrets($secrets);
        $c->save();
        AuditLog::record('connector.created', $request->user(), null, ['kind' => $kind, 'name' => $c->name]);

        $back = redirect()->route('connectors.edit', $c->uuid)->with('status', __('Saved. Press "Test the connection" to check it works, then new leads are copied there.'));

        return $kind === 'webhook' ? $back->with('signing_secret', $secrets['secret']) : $back;
    }

    public function edit(Connector $connector): View
    {
        $sendable = $this->backfillQuery($connector);

        return view('connectors.form', ['connector' => $connector, 'kind' => $connector->kind, 'kinds' => Connector::KINDS, 'backfillCount' => min((clone $sendable)->count(), self::BACKFILL_MAX),
            'counts' => $connector->deliveries()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'), 'host' => $connector->kind === 'webhook' ? parse_url((string) ($connector->secrets()['url'] ?? ''), PHP_URL_HOST) : null]);
    }

    public function update(Request $request, Connector $connector): RedirectResponse
    {
        $data = $this->validated($request, $connector->kind, false);
        $secrets = $connector->secrets();
        if ($connector->kind === 'webhook' && filled($data['url'] ?? null)) {
            $secrets['url'] = $data['url'];
        }
        if ($connector->kind !== 'webhook' && filled($data['token'] ?? null)) {
            $secrets['token'] = $data['token'];
        }
        $connector->name = $data['name'];
        $connector->active = $request->boolean('active');
        $connector->setSecrets($secrets);
        $connector->save();
        AuditLog::record('connector.updated', $request->user(), null, ['name' => $connector->name, 'active' => $connector->active]);

        return redirect()->route('connectors.edit', $connector->uuid)->with('status', __('Saved.'));
    }

    public function destroy(Request $request, Connector $connector): RedirectResponse
    {
        AuditLog::record('connector.removed', $request->user(), null, ['kind' => $connector->kind, 'name' => $connector->name]);
        $connector->delete();

        return redirect()->route('connectors.index')->with('status', __('Removed. Nothing already copied was changed in that tool.'));
    }

    public function test(Request $request, Connector $connector): RedirectResponse
    {
        try {
            $said = ConnectorPush::adapter($connector->kind)->test($connector->secrets());
            $connector->forceFill(['last_ok_at' => now(), 'last_error' => null, 'last_error_at' => null])->save();

            return redirect()->route('connectors.edit', $connector->uuid)->with('status', $said);
        } catch (CrmException $e) {
            $connector->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 240), 'last_error_at' => now()])->save();

            return redirect()->route('connectors.edit', $connector->uuid)->with('error', __('The test failed: :get_message', ['get_message' => $e->getMessage()]));
        }
    }

    public function rotate(Request $request, Connector $connector): RedirectResponse
    {
        abort_unless($connector->kind === 'webhook', 404);
        $secrets = $connector->secrets();
        $secrets['secret'] = 'rws_'.Str::random(40);
        $connector->setSecrets($secrets);
        $connector->save();
        AuditLog::record('connector.secret_rotated', $request->user(), null, ['name' => $connector->name]);

        return redirect()->route('connectors.edit', $connector->uuid)->with('status', __('New signing key made. Update the receiver, or it will refuse new messages.'))->with('signing_secret', $secrets['secret']);
    }

    /** Queues the leads that were saved before this tool was connected. Explicit and capped, because it puts real contacts into the client's own account. */
    public function backfill(Request $request, Connector $connector): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $n = 0;
        $this->backfillQuery($connector)->orderBy('id')->limit(self::BACKFILL_MAX)->get()->each(function (Lead $lead) use ($connector, &$n) {
            $d = ConnectorDelivery::firstOrCreate(['connector_id' => $connector->id, 'lead_id' => $lead->id], ['status' => 'pending', 'next_attempt_at' => now()]);
            $n += $d->wasRecentlyCreated ? 1 : 0;
        });
        AuditLog::record('connector.backfill', $request->user(), null, ['name' => $connector->name, 'queued' => $n]);

        return redirect()->route('connectors.edit', $connector->uuid)->with('status', trans_choice('{1} :count lead is queued. They are sent over the next minutes.|[0,*] :count leads are queued. They are sent over the next minutes.', $n, ['count' => $n]));
    }

    public function deliveries(Connector $connector): View
    {
        $rows = Paging::guard($connector->deliveries()->with('lead')->orderByDesc('id')->paginate(Paging::size())->withQueryString());

        return view('connectors.deliveries', ['connector' => $connector, 'rows' => $rows]);
    }

    public function retry(Request $request, Connector $connector, int $delivery): RedirectResponse
    {
        $d = $connector->deliveries()->whereKey($delivery)->whereIn('status', ['dead', 'pending', 'skipped'])->firstOrFail();
        abort_if($d->status === 'skipped', 422);
        $d = app(ConnectorPush::class)->retry($d);

        return redirect()->route('connectors.deliveries', $connector->uuid)->with($d->status === 'sent' ? 'status' : 'error', $d->status === 'sent' ? 'Sent.' : 'Not sent yet: '.($d->error ?? 'it will be tried again.'));
    }

    /** Synced, not erased, and not already queued for this tool. */
    private function backfillQuery(Connector $connector)
    {
        return Lead::where('status', Lead::STATUS_SYNCED)->whereNull('erased_at')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('connector_deliveries')
            ->whereColumn('connector_deliveries.lead_id', 'leads.id')->where('connector_deliveries.connector_id', $connector->id));
    }

    /** @return array<string,string> */
    private function validated(Request $request, string $kind, bool $creating): array
    {
        $rules = ['name' => ['required', 'string', 'min:2', 'max:80']];
        if ($kind === 'webhook') {
            $rules['url'] = [$creating ? 'required' : 'nullable', 'string', 'max:500'];
        } else {
            $rules['token'] = [$creating ? 'required' : 'nullable', 'string', 'min:10', 'max:300', 'regex:/^[A-Za-z0-9._\-:=+\/]+$/'];
        }
        $data = $request->validate($rules, ['token.regex' => __('The token has characters it should not have. Paste only the token, with no spaces.'), 'token.min' => __('That looks too short to be a token.')], ['url' => 'web address']);
        $data['name'] = trim($data['name']);
        if ($kind === 'webhook' && filled($data['url'] ?? null)) {
            $data['url'] = trim($data['url']);
            if ($why = SafeUrl::problem($data['url'])) {
                throw ValidationException::withMessages(['url' => $why]);
            }
        }

        return $data;
    }
}
