<?php

namespace App\Filament\Platform\Resources\TenantTypes;

use App\Filament\Platform\Resources\TenantTypes\Pages\ManageTenantTypes;
use App\Filament\Platform\Resources\TenantTypes\Schemas\TenantTypeForm;
use App\Filament\Platform\Resources\TenantTypes\Tables\TenantTypesTable;
use App\Models\TenantType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The kinds of business a tenant can be, edited in a modal on one page.
 *
 * A type in use may not be deleted. That guard is here rather than in
 * TenantTypePolicy because Gate::before answers for an admin before any policy
 * method runs; TenantTypeObserver and the foreign key refuse it as well.
 */
class TenantTypeResource extends Resource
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

    public static function getPages(): array
    {
        return [
            'index' => ManageTenantTypes::route('/'),
        ];
    }
}
