<?php

namespace App\Filament\Platform\Resources\Tenants;

use App\Filament\Platform\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Platform\Resources\Tenants\Pages\EditTenant;
use App\Filament\Platform\Resources\Tenants\Pages\ListTenants;
use App\Filament\Platform\Resources\Tenants\RelationManagers\UsersRelationManager;
use App\Filament\Platform\Resources\Tenants\Schemas\TenantForm;
use App\Filament\Platform\Resources\Tenants\Tables\TenantsTable;
use App\Models\Tenant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TenantResource extends Resource
{
    #[\Override]
    protected static ?string $model = Tenant::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    #[\Override]
    protected static ?int $navigationSort = 20;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'name';

    /**
     * The table names each tenant's type, so it is loaded with the rows.
     *
     * @return Builder<Tenant>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('tenantType');
    }

    public static function form(Schema $schema): Schema
    {
        return TenantForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TenantsTable::configure($table);
    }

    /**
     * The roster sits under the tenant's own record, below its form.
     */
    public static function getRelations(): array
    {
        return [
            UsersRelationManager::class,
        ];
    }

    /**
     * The line under a tenant's name: where it is served, what kind of
     * business it is, and whether its storefront is up.
     */
    public static function recordSummary(Model $record): string
    {
        if (! $record instanceof Tenant) {
            return '';
        }

        return implode(' · ', array_filter([
            $record->slug.'.'.config()->string('app.domain'),
            $record->resolvedTenantType()?->name,
            $record->is_active ? 'Open for business' : 'Storefront offline',
        ]));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenants::route('/'),
            'create' => CreateTenant::route('/create'),
            'edit' => EditTenant::route('/{record}/edit'),
        ];
    }
}
