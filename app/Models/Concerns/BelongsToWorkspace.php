<?php

namespace App\Models\Concerns;

use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $builder): void {
            $workspaceId = app(CurrentWorkspace::class)->id();

            if ($workspaceId === null) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->getModel()->getTable().'.workspace_id', $workspaceId);
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('workspace_id') === null) {
                $workspaceId = app(CurrentWorkspace::class)->id();
                if ($workspaceId !== null) {
                    $model->setAttribute('workspace_id', $workspaceId);
                }
            }
        });
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
