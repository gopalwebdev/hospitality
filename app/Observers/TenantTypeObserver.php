<?php

namespace App\Observers;

use App\Models\TenantType;
use LogicException;

/**
 * Keeps a tenant type in use from being deleted, and its default among its kinds.
 */
class TenantTypeObserver
{
    /**
     * A default the type does not offer would preselect a kind the form refuses.
     */
    public function saving(TenantType $type): void
    {
        if ($type->default_location_kind !== null && $type->location_kinds->doesntContain($type->default_location_kind)) {
            $type->default_location_kind = null;
        }
    }

    /**
     * Asks the database, never a loaded count: a count decides what a page
     * shows, not what may be destroyed. The foreign key refuses it as well.
     */
    public function deleting(TenantType $type): void
    {
        throw_if($type->tenants()->exists(), LogicException::class, 'A tenant type linked to a tenant may not be deleted.');
    }
}
