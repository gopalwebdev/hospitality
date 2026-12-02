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
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class UserForm
{
    /**
     * Where an account belongs is chosen once, while creating it, so only the
     * create form asks: the edit form is the account and its roles, and its
     * page's summary line says where it belongs.
     *
     * @param  list<Component>  $extraMain  sections a page adds under the main column
     */
    public static function configure(Schema $schema, array $extraMain = []): Schema
    {
        $main = [
            self::accountSection(),
            self::rolesSection(),
            ...$extraMain,
        ];

        return $schema
            ->columns(1)
            ->components($schema->getOperation() === 'create'
                ? [RecordLayout::make(main: $main, aside: [self::belongsToSection()])]
                : $main);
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

                // Accounts carry no password: sign-in codes are emailed here.
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(User::class, 'email', ignoreRecord: true)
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
            ]);
    }

    /**
     * A tenant's account or the product team's — one choice, made once.
     *
     * The product team hold every permission on every tenant, so the two are
     * never combined: choosing the product team takes the tenant away, and
     * UserObserver refuses the pair as a backstop. Moving an account later
     * would carry its roles across tenants, or hand the platform to one
     * tenant's owner, so the edit form does not offer it at all.
     */
    private static function belongsToSection(): Section
    {
        return Section::make('Belongs to')
            ->icon(Heroicon::OutlinedBuildingOffice2)
            ->compact()
            ->schema([
                ToggleButtons::make('is_admin')
                    ->hiddenLabel()
                    ->boolean(trueLabel: 'Product team', falseLabel: 'A tenant')
                    ->icons([
                        true => Heroicon::OutlinedShieldCheck,
                        false => Heroicon::OutlinedBuildingStorefront,
                    ])
                    ->colors([true => 'primary', false => 'primary'])
                    ->default(false)
                    ->grouped()
                    ->live(),

                // Options rather than ->relationship(): CreateUserAccount writes
                // the column and the tenant roster together.
                Select::make('tenant_id')
                    ->label('Tenant')
                    // once(): asked more than once per request while the form
                    // is built and validated.
                    ->options(fn (): array => once(fn (): array => Tenant::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()))
                    ->searchable()
                    ->required()
                    ->prefixIcon(Heroicon::OutlinedBuildingStorefront)
                    ->visible(fn (Get $get): bool => ! self::choosesProductTeam($get)),
            ]);
    }

    private static function rolesSection(): Section
    {
        return Section::make('Roles')
            ->icon(Heroicon::OutlinedIdentification)
            ->compact()
            ->schema([
                // The product team are granted everything by Gate::before, so a
                // role would add nothing; the section says so rather than
                // leaving a gap in the page.
                Text::make('The product team hold every permission, so they need no role.')
                    ->color('neutral')
                    ->visible(fn (Get $get, ?User $record): bool => self::isProductTeam($get, $record)),

                // Every role, including any carrying a product team permission:
                // deciding that is exactly what this panel is for. A tenant
                // panel is offered a filtered list. Roles are held per account,
                // not per tenant.
                RoleFields::roles()
                    ->hiddenLabel()
                    ->hidden(fn (Get $get, ?User $record): bool => self::isProductTeam($get, $record)),
            ]);
    }

    /**
     * Whether the account is the product team's: the record says once it
     * exists, the create form's choice says until then.
     */
    private static function isProductTeam(Get $get, ?User $record): bool
    {
        return $record instanceof User ? $record->isAdmin() : self::choosesProductTeam($get);
    }

    private static function choosesProductTeam(Get $get): bool
    {
        return filter_var($get('is_admin'), FILTER_VALIDATE_BOOLEAN);
    }
}
