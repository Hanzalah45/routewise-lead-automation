<?php

namespace App\Services\Dashboard;

use App\Support\SqlDialect;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The last N days as the workspace counts them (its own time zone), and "how many per day" over any query. */
final class Days
{
    /** @var list<Carbon> */
    public readonly array $days;

    private int $offset;

    public function __construct(public readonly int $count = 14)
    {
        $start = now(app(WorkspaceTime::class)->zone())->subDays($count - 1)->startOfDay();
        $this->offset = $start->offset;
        $this->days = array_map(fn (int $i) => $start->copy()->addDays($i), range(0, $count - 1));
    }

    public function since(): Carbon
    {
        return $this->days[0]->copy()->utc();
    }

    /** @return list<int> rows per day of $column, oldest first, from one grouped query */
    public function perDay($query, string $column): array
    {
        $day = SqlDialect::day($column, $this->offset);
        $rows = (clone $query)->where($column, '>=', $this->since())->toBase()->groupBy(DB::raw($day))
            ->selectRaw("{$day} as d, COUNT(*) as c")->pluck('c', 'd');

        return array_map(fn (Carbon $d) => (int) ($rows[$d->format('Y-m-d')] ?? 0), $this->days);
    }

    /** @return list<string> */
    public function labels(string $format = 'D j M'): array
    {
        return array_map(fn (Carbon $d) => $d->translatedFormat($format), $this->days);
    }
}
