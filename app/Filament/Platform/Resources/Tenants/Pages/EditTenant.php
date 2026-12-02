<?php

namespace App\Filament\Platform\Resources\Tenants\Pages;

use App\Filament\Concerns\HeadsPageWithRecord;
use App\Filament\Platform\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use Filament\Resources\Pages\EditRecord;

/**
 * A tenant's own page: its form, then its roster.
 *
 * No header actions. Opening the tenant's dashboard and deleting the tenant
 * are on its row in the tenants table; the site itself opens from the
 * subdomain in the heading's summary line.
 *
 * @extends EditRecord<Tenant>
 */
class EditTenant extends EditRecord
{
    use HeadsPageWithRecord;

    #[\Override]
    protected static string $resource = TenantResource::class;
}
