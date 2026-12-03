<?php

namespace App\Actions;

use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\Workspace;
use App\Services\PlanEntitlements;
use Illuminate\Validation\ValidationException;

class ToggleArchive
{
    public function __construct(private readonly PlanEntitlements $entitlements) {}

    /**
     * Toggle archive state on a Client or CatalogItem.
     *
     * @return 'archived'|'restored'
     */
    public function handle(Client|CatalogItem $model, Workspace $workspace): string
    {
        $isArchived = $model->archived_at !== null;

        if ($isArchived) {
            $resource = $model instanceof Client ? 'clients' : 'catalog_items';

            if (! $this->entitlements->canCreate($workspace, $resource)) {
                $limit = $this->entitlements->limit($workspace, $resource);
                $label = $model instanceof Client ? __('active clients') : __('active catalog items');

                throw ValidationException::withMessages([
                    'limit' => __('You have reached the Free plan limit of :limit :label.', [
                        'limit' => $limit,
                        'label' => $label,
                    ]),
                ]);
            }

            $model->update(['archived_at' => null]);

            return 'restored';
        }

        $model->update(['archived_at' => now()]);

        return 'archived';
    }
}
