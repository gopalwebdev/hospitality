<?php

namespace App\Filament\Platform\Resources\TenantTypes\Pages;

use App\Filament\Platform\Resources\TenantTypes\TenantTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListTenantTypes extends ListRecords
{
    #[\Override]
    protected static string $resource = TenantTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New tenant type')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }
}
