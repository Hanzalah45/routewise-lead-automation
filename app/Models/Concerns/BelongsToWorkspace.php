<?php

namespace App\Models\Concerns;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant isolation at the data-access layer.
 *  - Reads: every query is limited to the current workspace. With no workspace set, nothing matches (fail closed).
 *  - Writes: a new row takes the current workspace; creating without one, or into another workspace, is refused;
 *    moving an existing row to another workspace is refused.
 * Route-model binding goes through the same scope, so another customer's record id answers 404.
 * Code that must look across workspaces (a webhook finding its source, a scheduler) says so explicitly with
 * withoutGlobalScope('workspace') and then runs the rest inside CurrentWorkspace::runAs().
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $builder) {
            $id = app(CurrentWorkspace::class)->id();
            $column = $builder->getModel()->getTable().'.workspace_id';

            $id === null ? $builder->whereRaw('1 = 0') : $builder->where($column, $id);
        });

        static::creating(function (Model $model) {
            $current = app(CurrentWorkspace::class)->id();
            if ($current === null) {
                throw new \LogicException('No workspace is selected: refusing to create '.class_basename($model).'.');
            }
            if ($model->workspace_id === null) {
                $model->workspace_id = $current;
            } elseif ((int) $model->workspace_id !== $current) {
                throw new \LogicException('Refusing to create '.class_basename($model).' in another workspace.');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('workspace_id')) {
                throw new \LogicException('A '.class_basename($model).' cannot be moved to another workspace.');
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
