<?php

namespace App\Filament\Platform\Resources\Permissions;

use App\Filament\Platform\Resources\Permissions\Pages\ListPermissions;
use App\Filament\Platform\Resources\Permissions\Tables\PermissionsTable;
use App\Models\Permission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The permissions roles are built from, on the product team panel, read-only.
 *
 * Permissions are declared in App\Enums\Permission and seeded: a permission
 * means something only once code checks for it, so there is nothing to gain
 * from writing one by hand, and none is created or renamed here. Roles are
 * where permissions are handed out. What is left is a reference of what each
 * one allows and who holds it — all on the list itself, with no page per
 * permission — and deleting a leftover one code no longer declares and no
 * role holds.
 *
 * The delete guard sits on the resource rather than the policy because
 * Gate::before answers for an admin before any policy method runs.
 */
class PermissionResource extends Resource
{
    #[\Override]
    protected static ?string $model = Permission::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = 'Access control';

    #[\Override]
    protected static ?int $navigationSort = 20;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function table(Table $table): Table
    {
        return PermissionsTable::configure($table);
    }

    /**
     * A permission is deletable only when no role holds it and the code does
     * not declare it. Permission::undeletableReason() owns that question.
     */
    public static function canDelete(Model $record): bool
    {
        return (! $record instanceof Permission || $record->undeletableReason() === null) && parent::canDelete($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPermissions::route('/'),
        ];
    }
}
