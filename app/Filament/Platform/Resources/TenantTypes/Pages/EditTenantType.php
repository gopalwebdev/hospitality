<?php

namespace App\Filament\Platform\Resources\TenantTypes\Pages;

use App\Filament\Concerns\HeadsPageWithRecord;
use App\Filament\Platform\Resources\TenantTypes\TenantTypeResource;
use App\Models\TenantType;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @extends EditRecord<TenantType>
 */
class EditTenantType extends EditRecord
{
    use HeadsPageWithRecord;

    #[\Override]
    protected static string $resource = TenantTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Shown only while no tenant is of this type, which the resource
            // decides; the list says why when it is not.
            DeleteAction::make()
                ->visible(fn (TenantType $record): bool => TenantTypeResource::canDelete($record)),
        ];
    }
}
