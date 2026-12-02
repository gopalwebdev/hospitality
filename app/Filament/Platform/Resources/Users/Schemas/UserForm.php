<?php

namespace App\Filament\Platform\Resources\Users\Schemas;

use App\Filament\Schemas\RecordLayout;
use App\Filament\Schemas\RoleFields;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class UserForm
{
    /**
     * @param  list<Component>  $extraMain  sections a page adds under the main column
     */
    public static function configure(Schema $schema, array $extraMain = []): Schema
    {
        // Who the account is and what it may do in the main column; where it
        // belongs, which is settled when it is opened, in the aside.
        return $schema
            ->columns(1)
            ->components([
                RecordLayout::make(
                    main: [
                        self::accountSection(),
                        self::rolesSection(),
                        ...$extraMain,
                    ],
                    aside: [
                        self::belongsToSection(),
                    ],
                ),
            ]);
    }

    private static function accountSection(): Section
    {
        return Section::make('Account')
            ->icon(Heroicon::OutlinedUser)
            ->compact()
            ->columns(['default' => 1, 'lg' => 2])
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->prefixIcon(Heroicon::OutlinedUser),

                // Accounts carry no password: sign-in codes are
                // emailed here.
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(User::class, 'email', ignoreRecord: true)
                    ->prefixIcon(Heroicon::OutlinedEnvelope),
            ]);
    }

    private static function belongsToSection(): Section
    {
        return Section::make('Belongs to')
            ->icon(Heroicon::OutlinedBuildingOffice2)
            ->compact()
            ->schema([
                // Null is what "Product team" means on the users
                // table. It grants nothing by itself, which is why
                // the toggle below is a separate answer. Options
                // rather than ->relationship(): the create page
                // hands the id to an action that writes the column
                // and the tenant roster together.
                //
                // Where an account belongs is settled when it is
                // opened. Moving one to another tenant would carry
                // its roles across with it, and moving one to the
                // product team would hand the whole platform to a
                // single tenant's owner — so it is offered once
                // and read-only after.
                Select::make('tenant_id')
                    ->label('Tenant')
                    // once(): asked more than once per request
                    // while the form is built and validated.
                    ->options(fn (): array => once(fn (): array => Tenant::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()))
                    ->searchable()
                    ->live()
                    ->placeholder('None — the platform')
                    ->prefixIcon(Heroicon::OutlinedBuildingStorefront)
                    ->disabled(fn (?User $record): bool => $record instanceof User)
                    ->dehydrated(fn (?User $record): bool => ! $record instanceof User)
                    ->hintIcon(
                        fn (?User $record): ?Heroicon => $record instanceof User ? Heroicon::OutlinedLockClosed : null,
                        tooltip: 'Settled when the account was opened. An account never moves between tenants.',
                    ),

                // The product team hold every permission on every
                // tenant, so it is never combined with a tenant;
                // UserObserver refuses the pair as a backstop.
                Toggle::make('is_admin')
                    ->label('Product team')
                    ->inline(false)
                    ->live()
                    ->disabled(fn (?User $record, Get $get): bool => self::isSignedInUser($record) || filled($get('tenant_id')))
                    ->dehydrated(fn (?User $record, Get $get): bool => ! self::isSignedInUser($record) && blank($get('tenant_id')))
                    ->hintIcon(
                        fn (?User $record, Get $get): ?Heroicon => self::isSignedInUser($record) || filled($get('tenant_id')) ? Heroicon::OutlinedLockClosed : null,
                        tooltip: fn (?User $record): string => self::isSignedInUser($record)
                            ? 'You cannot take yourself off the product team.'
                            : 'An account that belongs to a tenant cannot be on the product team.',
                    ),
            ]);
    }

    private static function rolesSection(): Section
    {
        return Section::make('Roles')
            ->icon(Heroicon::OutlinedIdentification)
            ->compact()
            ->schema([
                // The product team are granted everything by Gate::before,
                // so a role would add nothing; the section says so rather
                // than leaving a gap in the page.
                Text::make('The product team hold every permission, so they need no role.')
                    ->color('neutral')
                    ->visible(fn (Get $get): bool => self::isProductTeam($get)),

                // Every role, including any carrying a product team
                // permission: deciding that is exactly what this panel
                // is for. A tenant panel is offered a filtered list.
                // Roles are held per account, not per tenant.
                RoleFields::roles()
                    ->hiddenLabel()
                    ->hidden(fn (Get $get): bool => self::isProductTeam($get)),
            ]);
    }

    /**
     * Whether the form describes a product team account, which holds no role.
     */
    private static function isProductTeam(Get $get): bool
    {
        return (bool) $get('is_admin') && blank($get('tenant_id'));
    }

    /**
     * Whether this is the account of whoever is looking at the form.
     *
     * Nobody takes their own product team badge off: it is the one change
     * that can lock the last admin out of the platform.
     */
    private static function isSignedInUser(?User $record): bool
    {
        return Filament::auth()->user()?->is($record) ?? false;
    }
}
