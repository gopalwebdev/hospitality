<?php

namespace App\Filament\Platform\Resources\TenantTypes\Pages;

use App\Filament\Platform\Resources\TenantTypes\TenantTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class ManageTenantTypes extends ManageRecords
{
    #[\Override]
    protected static string $resource = TenantTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New tenant type')
                ->icon(Heroicon::OutlinedPlus)
                ->modalWidth(Width::Large),
        ];
    }
}
