<?php

namespace App\Filament\Platform\Resources\Tenants\Pages;

use App\Filament\Concerns\HeadsPageWithRecord;
use App\Filament\Platform\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

/**
 * @extends EditRecord<Tenant>
 */
class EditTenant extends EditRecord
{
    use HeadsPageWithRecord;

    #[\Override]
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // The tenant menu is off in the tenant panel, so this is how an
            // admin supporting one tenant gets into it (TenantsTable does the
            // same from the list).
            Action::make('openDashboard')
                ->label('Open dashboard')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->iconButton()
                ->tooltip('Open dashboard')
                ->color('gray')
                ->url(fn (): string => $this->getRecord()->signInUrl())
                ->openUrlInNewTab(),

            DeleteAction::make()
                ->label('Delete tenant')
                ->icon(Heroicon::OutlinedTrash)
                ->iconButton()
                ->tooltip('Delete tenant'),
        ];
    }
}
