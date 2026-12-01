<?php

namespace App\Filament\Tenant\Resources\Users\Pages;

use App\Actions\Tenants\SetTenantUserRoles;
use App\Filament\Schemas\FormData;
use App\Filament\Tenant\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    #[\Override]
    protected static string $resource = UserResource::class;

    /**
     * Show the roles the account currently holds.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        $data['roles'] = $record instanceof User
            ? $record->roles->pluck('name')->all()
            : [];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // A disabled roles field is never dehydrated, so an absent key means
        // "leave them alone" rather than "clear them".
        $roleNames = array_key_exists('roles', $data)
            ? FormData::strings($data, 'roles')
            : null;

        unset($data['roles']);

        $record->update($data);

        if ($roleNames !== null && $record instanceof User) {
            app(SetTenantUserRoles::class)($record, $roleNames);
        }

        return $record->refresh();
    }
}
