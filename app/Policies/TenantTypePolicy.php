<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\TenantType;
use App\Models\User;

/**
 * Who may manage the kinds of business a tenant can be.
 *
 * Part of running the tenant roster, so it is tenant.manage throughout: in
 * practice only an admin passes, through the Gate::before in AppServiceProvider.
 * Whether a particular type may be deleted is TenantTypeResource::canDelete(),
 * because Gate::before answers for an admin before any policy method runs.
 */
class TenantTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::TenantManage->value);
    }

    public function view(User $user, TenantType $tenantType): bool
    {
        return $user->can(Permission::TenantManage->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::TenantManage->value);
    }

    public function update(User $user, TenantType $tenantType): bool
    {
        return $user->can(Permission::TenantManage->value);
    }

    public function delete(User $user, TenantType $tenantType): bool
    {
        return $user->can(Permission::TenantManage->value);
    }
}
