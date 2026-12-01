<?php

namespace App\Http\Controllers;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Services\Privacy\PersonData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Privacy requests: find everything held about one person by email or phone, download it, or erase it. Admins and owners only (route-level "manage"
 * gate). Every download and erasure is written to the audit trail with a fingerprint, never the person's details.
 */
class PrivacyController extends Controller
{
    public function index(Request $request, PersonData $people): View
    {
        $q = trim((string) $request->query('q', ''));
        $found = null;
        $error = null;
        $id = null;
        if ($q !== '') {
            try {
                $id = $people->parse($q);
                $found = $people->find($id);
            } catch (RuleViolation $e) {
                $error = $e->getMessage();
            }
        }

        return view('privacy.index', [
            'q' => $q, 'found' => $found, 'id' => $id, 'error' => $error,
            'recent' => AuditLog::with('user')->whereIn('action', ['privacy.exported', 'privacy.erased'])->orderByDesc('id')->limit(20)->get(),
            'nothing' => $found !== null && $this->isEmpty($found),
            // Only a CRM running somewhere else holds copies that erasing here cannot reach; HizFlow's own CRM is covered.
            'externalCrm' => (($crm = \App\Services\Crm\CrmConnection::config())['driver'] ?? 'native') === 'mock' && filled($crm['base_url'] ?? null),
        ]);
    }

    public function export(Request $request, PersonData $people): Response|RedirectResponse
    {
        try {
            $id = $people->parse((string) $request->query('q', ''));
        } catch (RuleViolation $e) {
            return redirect()->route('privacy.index')->with('error', $e->getMessage());
        }
        $found = $people->find($id);
        if ($this->isEmpty($found)) {
            return redirect()->route('privacy.index', ['q' => $request->query('q')])->with('error', __('Nothing is held about that person, so there is nothing to download.'));
        }
        AuditLog::record('privacy.exported', $request->user(), null, ['fingerprint' => $people->fingerprint($id), 'found' => array_filter($found['counts'])]);

        return response(json_encode($people->export($id, $found), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="their-data-'.now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function erase(Request $request, PersonData $people): RedirectResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:254'],
            'confirm' => ['required', 'string'],
            'reference' => ['nullable', 'string', 'max:120'],
        ], ['confirm.required' => __('Type ERASE to confirm.')]);
        if (trim($data['confirm']) !== 'ERASE') {
            return back()->withInput()->with('error', __('Nothing was erased. Type ERASE (capital letters) in the box to confirm.'));
        }
        try {
            $id = $people->parse($data['q']);
        } catch (RuleViolation $e) {
            return redirect()->route('privacy.index')->with('error', $e->getMessage());
        }
        $found = $people->find($id);
        if ($this->isEmpty($found)) {
            return redirect()->route('privacy.index', ['q' => $data['q']])->with('error', __('Nothing is held about that person any more. Nothing was changed.'));
        }
        if ($found['team_member']) {
            return redirect()->route('privacy.index', ['q' => $data['q']])->with('error', __('This address belongs to a member of your team. Remove them on the People page instead. Nothing was changed.'));
        }

        $done = $people->erase($id, $found, $request->user(), $data['reference'] ?? null);

        return redirect()->route('privacy.index')->with('status', __('Erased. :summary', ['summary' => $this->summary($done)]));
    }

    /** @param  array<string,mixed>  $found */
    private function isEmpty(array $found): bool
    {
        return array_sum(array_filter($found['counts'], 'is_int')) === 0;
    }

    /** @param  array<string,int>  $done */
    private function summary(array $done): string
    {
        $words = ['leads' => 'lead', 'contacts' => 'contact', 'messages' => 'message', 'calls' => 'call', 'in_trash' => 'trash copy', 'unmatched' => 'unmatched message', 'demo_crm' => 'demo CRM contact'];
        $parts = [];
        foreach ($words as $key => $word) {
            if (! empty($done[$key])) {
                $parts[] = $done[$key].' '.$word.($done[$key] === 1 ? '' : ($key === 'in_trash' ? 'ies' : 's'));
            }
        }

        return $parts ? ucfirst(implode(', ', $parts)).' handled.' : 'Done.';
    }
}
