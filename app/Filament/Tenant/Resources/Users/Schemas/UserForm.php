<?php

namespace App\Filament\Tenant\Resources\Users\Schemas;

use App\Filament\Schemas\RoleFields;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Person')
                    ->icon(Heroicon::OutlinedUser)
                    ->compact()
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->prefixIcon(Heroicon::OutlinedUser),

                        // Deliberately not unique: an address that already has an
                        // account joins this tenant on that account rather than
                        // being refused. AddUserToTenant does the joining.
                        TextInput::make('email')
                            ->label('Email address')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->prefixIcon(Heroicon::OutlinedEnvelope),
                    ]),

                Section::make('Role')
                    ->icon(Heroicon::OutlinedIdentification)
                    ->compact()
                    ->schema([
                        // Roles go through SetTenantUserRoles, which is what keeps
                        // a tenant from handing out product team access or
                        // reaching into another tenant's staff. A role carrying a
                        // product team permission is never an option here.
                        RoleFields::roles(assignableWithinTenant: true)
                            ->hiddenLabel()
                            ->disabled(fn (?User $record): bool => self::staffsSeveralTenants($record))
                            // Why the boxes are locked, named on hover rather than
                            // as a line of prose under them (.ai/rules/filament.md).
                            ->hintIcon(
                                fn (?User $record): ?Heroicon => self::staffsSeveralTenants($record) ? Heroicon::OutlinedLockClosed : null,
                                tooltip: 'This person staffs more than one tenant, so only the product team can change their roles.',
                            ),
                    ]),
            ]);
    }

    /**
     * Asked twice while the form renders — to disable the roles and to say why.
     */
    private static function staffsSeveralTenants(?User $record): bool
    {
        return $record instanceof User && $record->staffsSeveralTenants();
    }
}
