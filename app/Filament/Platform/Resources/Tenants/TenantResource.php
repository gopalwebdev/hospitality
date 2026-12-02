<?php

namespace App\Filament\Platform\Resources\Tenants;

use App\Filament\Contracts\SummarisesRecords;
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
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class TenantResource extends Resource implements SummarisesRecords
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
        return Tenant::query()->with('tenantType');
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
     * The line under a tenant's name: where it is served — a link to the site,
     * opening in a new tab — what kind of business it is, and whether its
     * storefront is up.
     */
    public static function recordSummary(Model $record): string|Htmlable
    {
        if (! $record instanceof Tenant) {
            return '';
        }

        $site = sprintf(
            '<a href="%s" target="_blank" rel="noopener" style="text-decoration: underline; text-underline-offset: 3px">%s</a>',
            e($record->storefrontUrl()),
            e($record->slug.'.'.config()->string('app.domain')),
        );

        return new HtmlString(implode(' · ', array_filter([
            $site,
            e((string) $record->resolvedTenantType()?->name),
            $record->is_active ? 'Open for business' : 'Storefront offline',
        ])));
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
