<?php

namespace App\Filament\Schemas;

use App\Models\Role;
use Filament\Forms\Components\CheckboxList;
use Filament\Support\Enums\GridDirection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The roles an account holds, as a checkbox per role saying who it is for.
 *
 * Shared by the product team's account form and a tenant's own users form.
 * They differ only in which roles they offer: a tenant panel is never offered
 * a role carrying a product team permission (Role::assignableWithinTenant()).
 *
 * The state is role names, the same array the actions saving it take, and it
 * is never bound with ->relationship(): SetUserRoles and SetTenantUserRoles go
 * through Spatie so its permission cache is flushed (.ai/rules/filament.md).
 */
final class RoleFields
{
    public static function roles(bool $assignableWithinTenant = false): CheckboxList
    {
        return CheckboxList::make('roles')
            ->options(fn (): array => self::offered($assignableWithinTenant)
                ->mapWithKeys(fn (Role $role): array => [$role->name => Str::headline($role->name)])
                ->all())
            ->descriptions(fn (): array => self::offered($assignableWithinTenant)
                ->mapWithKeys(fn (Role $role): array => [$role->name => $role->description()])
                ->filter()
                ->all())
            ->columns(['default' => 1, 'md' => 3])
            ->gridDirection(GridDirection::Row);
    }

    /**
     * The roles offered, read once per request: options, descriptions and the
     * validation of what was submitted all ask for them.
     *
     * @return Collection<int, Role>
     */
    private static function offered(bool $assignableWithinTenant): Collection
    {
        return once(function () use ($assignableWithinTenant): Collection {
            $query = Role::query()->select(['id', 'name'])->orderBy('name');

            if ($assignableWithinTenant) {
                $query->assignableWithinTenant();
            }

            return collect($query->get()->all());
        });
    }
}
