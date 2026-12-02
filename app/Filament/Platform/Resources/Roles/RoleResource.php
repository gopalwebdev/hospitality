<?php

namespace App\Filament\Platform\Resources\Roles;

use App\Filament\Contracts\SummarisesRecords;
use App\Filament\Platform\Resources\Roles\Pages\CreateRole;
use App\Filament\Platform\Resources\Roles\Pages\EditRole;
use App\Filament\Platform\Resources\Roles\Pages\ListRoles;
use App\Filament\Platform\Resources\Roles\Schemas\RoleForm;
use App\Filament\Platform\Resources\Roles\Tables\RolesTable;
use App\Models\Role;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The roles every tenant assigns from, on the product team panel.
 *
 * Access is RolePolicy's business. What this class adds is the one rule a
 * policy cannot express: whether a *particular* role may be deleted. A built-in
 * role — one declared in App\Enums\Role — may have its permissions edited
 * freely, but never renamed or deleted, because code refers to it by name.
 *
 * That guard is stated here rather than in the policy because the Gate::before
 * in AppServiceProvider answers true for the product team before any policy
 * method runs, and the product team is exactly who reaches this page.
 */
class RoleResource extends Resource implements SummarisesRecords
{
    #[\Override]
    protected static ?string $model = Role::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = 'Access control';

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return RoleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RolesTable::configure($table);
    }

    /**
     * A role is deletable only when nothing depends on it: Role::undeletableReason()
     * owns that question, and the table shows whatever it says.
     */
    public static function canDelete(Model $record): bool
    {
        return (! $record instanceof Role || $record->undeletableReason() === null) && parent::canDelete($record);
    }

    /**
     * An edit or view page's record carries how many accounts hold it and how
     * many permissions it grants: its heading, its delete button and
     * Role::undeletableReason() all ask, and read the loaded counts.
     *
     * @return Builder<Role>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return Role::query()->withCount(['permissions', 'users']);
    }

    /**
     * The line under a role's name: whether code owns it, what it grants, who holds it.
     */
    public static function recordSummary(Model $record): string|Htmlable
    {
        if (! $record instanceof Role) {
            return '';
        }

        if (! array_key_exists('users_count', $record->getAttributes())) {
            $record->loadCount(['permissions', 'users']);
        }

        $permissions = $record->permissions_count ?? 0;
        $users = $record->users_count ?? 0;

        return implode(' · ', [
            $record->isBuiltIn() ? 'Built in' : 'Custom',
            sprintf('%d %s', $permissions, $permissions === 1 ? 'permission' : 'permissions'),
            sprintf('held by %d %s', $users, $users === 1 ? 'account' : 'accounts'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
