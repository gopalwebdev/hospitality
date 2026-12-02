<?php

namespace App\Filament\Tenant\Resources\Users\Schemas;

use App\Filament\Schemas\RoleFields;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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

                        // One email belongs to one tenant only, so an address with
                        // an account anywhere is refused — by AddUserToTenant,
                        // the one place that asks, whose error CreateUser shows
                        // under this field. Read-only once the account exists: it is how
                        // the person signs in, so only they change it, from their
                        // profile, with a code sent to the new address.
                        TextInput::make('email')
                            ->label('Email address')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->disabled(fn (?User $record): bool => $record instanceof User)
                            ->dehydrated(fn (?User $record): bool => ! $record instanceof User)
                            ->prefixIcon(Heroicon::OutlinedEnvelope),

                        // Blocking stops the account signing in and ends a session
                        // already open. Nobody blocks themselves; that is the one
                        // block with nobody left to lift it.
                        Toggle::make('is_active')
                            ->label('Active')
                            ->onIcon(Heroicon::Check)
                            ->offIcon(Heroicon::NoSymbol)
                            ->onColor('success')
                            ->offColor('danger')
                            ->visibleOn('edit')
                            ->disabled(fn (?User $record): bool => $record instanceof User && Filament::auth()->user()?->is($record) === true)
                            ->dehydrated(fn (?User $record): bool => ! ($record instanceof User && Filament::auth()->user()?->is($record) === true))
                            ->hintIcon(
                                fn (?User $record): ?Heroicon => $record instanceof User && Filament::auth()->user()?->is($record) === true ? Heroicon::OutlinedLockClosed : null,
                                tooltip: 'You cannot block your own account.',
                            ),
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
