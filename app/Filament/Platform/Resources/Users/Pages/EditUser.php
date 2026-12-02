<?php

namespace App\Filament\Platform\Resources\Users\Pages;

use App\Actions\Users\SetUserRoles;
use App\Filament\Concerns\HeadsPageWithRecord;
use App\Filament\Platform\Resources\Users\UserResource;
use App\Filament\Schemas\FormData;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

class EditUser extends EditRecord
{
    use HeadsPageWithRecord;

    #[\Override]
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (User $record): bool => UserResource::canDelete($record)),
        ];
    }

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
     * Save the account, then sync its roles through SetUserRoles.
     *
     * Roles go through the action rather than a bound relationship so
     * Spatie's permission cache is flushed with them. Where the account
     * belongs is not on this form at all: it is settled when the account is
     * created.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $roleNames = array_key_exists('roles', $data)
            ? FormData::strings($data, 'roles')
            : null;

        unset($data['roles']);

        $oldEmail = $record instanceof User ? $record->email : null;

        $record->update($data);

        // Only the product team change an email (.ai/rules/users.md). The old
        // address is told, so a change its owner did not expect is noticed.
        if ($record instanceof User && $oldEmail !== null && $record->wasChanged('email')) {
            Notification::route('mail', $oldEmail)->notify(new EmailChangedNotification($record->email));
        }

        // A hidden roles list (the product team's) is not dehydrated, so an
        // absent key means "leave them alone" rather than "clear them".
        if ($record instanceof User && $roleNames !== null) {
            app(SetUserRoles::class)($record, $roleNames);

            // Reloaded so the refilled form shows what was just synced.
            $record->load('roles');
        }

        // Not refresh(): with nothing changed, re-reading the row the page
        // already loaded is a duplicate query.
        return $record;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Account saved';
    }
}
