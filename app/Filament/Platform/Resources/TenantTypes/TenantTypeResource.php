<?php

namespace App\Filament\Platform\Resources\TenantTypes;

use App\Enums\LocationKind;
use App\Filament\Contracts\SummarisesRecords;
use App\Filament\Platform\Resources\TenantTypes\Pages\CreateTenantType;
use App\Filament\Platform\Resources\TenantTypes\Pages\EditTenantType;
use App\Filament\Platform\Resources\TenantTypes\Pages\ListTenantTypes;
use App\Filament\Platform\Resources\TenantTypes\Schemas\TenantTypeForm;
use App\Filament\Platform\Resources\TenantTypes\Tables\TenantTypesTable;
use App\Models\TenantType;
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
 * The kinds of business a tenant can be, with a list, a create page and an
 * edit page like every other product team resource.
 *
 * A type in use may not be deleted. That guard is here rather than in
 * TenantTypePolicy because Gate::before answers for an admin before any policy
 * method runs; TenantTypeObserver and the foreign key refuse it as well.
 */
class TenantTypeResource extends Resource implements SummarisesRecords
{
    #[\Override]
    protected static ?string $model = TenantType::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    /**
     * Set up once and rarely changed, so it sits below the everyday pages.
     */
    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = 'Configuration';

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return TenantTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TenantTypesTable::configure($table);
    }

    /**
     * Deletable only while no tenant is of this type: TenantType::undeletableReason()
     * owns that question, and the table shows whatever it says.
     */
    public static function canDelete(Model $record): bool
    {
        return (! $record instanceof TenantType || $record->undeletableReason() === null) && parent::canDelete($record);
    }

    /**
     * The edit page's record carries how many tenants are of it: its summary
     * line and its delete button both ask.
     *
     * @return Builder<TenantType>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return TenantType::query()->withCount('tenants');
    }

    /**
     * The line under a type's name: what locations it offers, what a new one
     * starts as, and how many tenants are of it.
     */
    public static function recordSummary(Model $record): string|Htmlable
    {
        if (! $record instanceof TenantType) {
            return '';
        }

        $tenants = $record->tenants_count ?? $record->tenants()->count();

        return implode(' · ', [
            $record->location_kinds->map(fn (LocationKind $kind): string => $kind->label())->join(', '),
            'New locations start as '.($record->default_location_kind?->label() ?? 'whatever is picked'),
            sprintf('%d %s', $tenants, $tenants === 1 ? 'tenant' : 'tenants'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenantTypes::route('/'),
            'create' => CreateTenantType::route('/create'),
            'edit' => EditTenantType::route('/{record}/edit'),
        ];
    }
}
