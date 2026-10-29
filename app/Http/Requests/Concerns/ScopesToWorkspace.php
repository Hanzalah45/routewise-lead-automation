<?php

namespace App\Http\Requests\Concerns;

use App\Support\CurrentWorkspace;
use Illuminate\Validation\Rule;

/** Rules that only accept ids belonging to the current workspace, so a forged id from another customer fails validation. */
trait ScopesToWorkspace
{
    protected function inWorkspace(string $table): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists($table, 'id')->where('workspace_id', app(CurrentWorkspace::class)->id());
    }

    protected function uniqueInWorkspace(string $table, string $column, ?int $ignoreId = null): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique($table, $column)->where('workspace_id', app(CurrentWorkspace::class)->id())->ignore($ignoreId);
    }
}
