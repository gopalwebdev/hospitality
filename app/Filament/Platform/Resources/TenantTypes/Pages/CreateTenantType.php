<?php

namespace App\Filament\Platform\Resources\TenantTypes\Pages;

use App\Filament\Platform\Resources\TenantTypes\TenantTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTenantType extends CreateRecord
{
    #[\Override]
    protected static string $resource = TenantTypeResource::class;

    /**
     * Named like the list page's button that leads here.
     */
    public function getTitle(): string
    {
        return 'New tenant type';
    }
}
