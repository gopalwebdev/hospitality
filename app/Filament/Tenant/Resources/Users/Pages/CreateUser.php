<?php

namespace App\Filament\Tenant\Resources\Users\Pages;

use App\Actions\Tenants\AddUserToTenant;
use App\Filament\Schemas\FormData;
use App\Filament\Tenant\Resources\Users\UserResource;
use App\Models\Tenant;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;

class CreateUser extends CreateRecord
{
    #[\Override]
    protected static string $resource = UserResource::class;

    /**
     * Open an account on this tenant. An address that already has an account
     * anywhere is refused: one email belongs to one tenant only.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $tenant = Filament::getTenant();

        throw_unless($tenant instanceof Tenant, LogicException::class, 'Adding a user requires a tenant.');

        try {
            return app(AddUserToTenant::class)(
                $tenant,
                FormData::text($data, 'name') ?? '',
                FormData::text($data, 'email') ?? '',
                FormData::strings($data, 'roles'),
            );
        } catch (ValidationException $exception) {
            // The action names the field by its own key; the form keeps it
            // under data.
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $errors[str_starts_with($key, 'data.') ? $key : 'data.'.$key] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
