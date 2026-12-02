<?php

namespace App\Services\Platform;

use App\Models\Workspace;
use App\Support\SqlDialect;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The graphs of the super admin overview. Like PlatformReport, only counts of what customers keep and the account data of the
 * platform itself: never a customer's lead, contact, message or note. Days are UTC.
 */
class PlatformCharts
{
    private const DAYS = 30;

    private const WEEKS = 12;

    /** @return array<string,mixed> */
    public function build(): array
    {
        $days = array_map(fn (int $i) => now()->utc()->startOfDay()->subDays(self::DAYS - 1 - $i), range(0, self::DAYS - 1));
        $weeks = array_map(fn (int $i) => now()->utc()->startOfWeek()->subWeeks(self::WEEKS - 1 - $i), range(0, self::WEEKS - 1));

        return [
            'days' => array_map(fn (Carbon $d) => $d->format('j M'), $days),
            'enquiries' => $this->perDay(DB::table('leads'), 'received_at', $days),
            'sign_ins' => $this->perDay(DB::table('audit_logs')->where('action', 'auth.login'), 'created_at', $days),
            'weeks' => array_map(fn (Carbon $w) => $w->format('j M'), $weeks),
            'new_companies' => $this->perWeek('workspaces', $weeks),
            'new_people' => $this->perWeek('users', $weeks),
            'plans' => Workspace::selectRaw('plan, count(*) c')->groupBy('plan')->orderByDesc('c')->pluck('c', 'plan')
                ->map(fn ($count, $plan) => ['label' => config("plans.plans.{$plan}.name") ?? $plan, 'value' => (int) $count, 'href' => route('superadmin.workspaces', ['plan' => $plan])])->values()->all(),
            'busiest' => $this->busiest(),
            'security' => $this->security(),
            'tokens' => DB::table('api_tokens')->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count(),
        ];
    }

    /** @param  list<Carbon>  $days  @return list<int> */
    private function perDay($query, string $column, array $days): array
    {
        $day = SqlDialect::day($column);
        $rows = $query->where($column, '>=', $days[0])->groupBy(DB::raw($day))->selectRaw("{$day} as d, COUNT(*) as c")->pluck('c', 'd');

        return array_map(fn (Carbon $d) => (int) ($rows[$d->format('Y-m-d')] ?? 0), $days);
    }

    /** Counted day by day in the database and added up per week here, so SQLite and MySQL need no week function. */
    private function perWeek(string $table, array $weeks): array
    {
        $day = SqlDialect::day('created_at');
        $rows = DB::table($table)->where('created_at', '>=', $weeks[0])->groupBy(DB::raw($day))->selectRaw("{$day} as d, COUNT(*) as c")->pluck('c', 'd');
        $totals = array_fill(0, count($weeks), 0);
        foreach ($rows as $date => $count) {
            $start = Carbon::parse($date, 'UTC')->startOfWeek()->format('Y-m-d');
            foreach ($weeks as $i => $week) {
                if ($week->format('Y-m-d') === $start) {
                    $totals[$i] += (int) $count;
                }
            }
        }

        return $totals;
    }

    /** The ten companies with the most enquiries in the last 30 days: a name and a count. */
    private function busiest(): array
    {
        return DB::table('leads')->join('workspaces', 'workspaces.id', '=', 'leads.workspace_id')->where('leads.received_at', '>=', now()->subDays(self::DAYS))
            ->groupBy('workspaces.id', 'workspaces.uuid', 'workspaces.name')->orderByDesc('c')->limit(10)
            ->selectRaw('workspaces.uuid, workspaces.name, COUNT(*) as c')->get()
            ->map(fn ($w) => ['label' => $w->name, 'value' => (int) $w->c, 'href' => route('superadmin.workspace', $w->uuid)])->all();
    }

    /** How many owners and admins have two-factor sign-in on. */
    private function security(): array
    {
        $admins = DB::table('users')->whereExists(fn ($q) => $q->from('workspace_user')->whereColumn('workspace_user.user_id', 'users.id')
            ->where('workspace_user.status', 'active')->whereIn('workspace_user.role', ['owner', 'admin']));
        $total = (clone $admins)->count();
        $on = (clone $admins)->whereNotNull('two_factor_confirmed_at')->count();

        return ['on' => $on, 'off' => $total - $on];
    }
}
