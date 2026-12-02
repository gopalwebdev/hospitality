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
use Filament\Infolists\Components\TextEntry;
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
     * create form asks it, in the aside. The edit form's aside is the
     * account's status and what is settled about it, read-only.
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

        $aside = $schema->getOperation() === 'create'
            ? [self::belongsToSection()]
            : [self::statusSection(), self::detailsSection()];

        return $schema
            ->columns(1)
            ->components([RecordLayout::make(main: $main, aside: $aside)]);
    }

    /**
     * Whether the account may sign in, beside the account it governs.
     */
    private static function statusSection(): Section
    {
        return Section::make('Status')
            ->icon(Heroicon::OutlinedSignal)
            ->compact()
            ->schema([
                // Blocking stops the account signing in and ends a session
                // already open. Nobody blocks themselves; that is the one
                // block with nobody left to lift it.
                Toggle::make('is_active')
                    ->label('Active')
                    ->onIcon(Heroicon::Check)
                    ->offIcon(Heroicon::NoSymbol)
                    ->onColor('success')
                    ->offColor('danger')
                    ->disabled(fn (?User $record): bool => self::isSignedInUser($record))
                    ->dehydrated(fn (?User $record): bool => ! self::isSignedInUser($record))
                    ->hintIcon(
                        fn (?User $record): ?Heroicon => self::isSignedInUser($record) ? Heroicon::OutlinedLockClosed : null,
                        tooltip: 'You cannot block your own account.',
                    ),
            ]);
    }

    /**
     * What is settled about the account, read-only: where it belongs, which
     * was chosen when it was opened (.ai/rules/users.md), and its history.
     */
    private static function detailsSection(): Section
    {
        return Section::make('Details')
            ->icon(Heroicon::OutlinedInformationCircle)
            ->compact()
            ->schema([
                TextEntry::make('belongs_to')
                    ->label('Belongs to')
                    ->state(fn (User $record): string => match (true) {
                        $record->isAdmin() => 'Product team',
                        $record->tenant_id !== null => $record->loadMissing('tenant')->tenant?->name ?? 'A tenant',
                        default => 'No tenant',
                    })
                    ->badge()
                    ->color(fn (User $record): string => $record->isAdmin() ? 'primary' : 'gray')
                    ->icon(fn (User $record): Heroicon => $record->isAdmin() ? Heroicon::OutlinedShieldCheck : Heroicon::OutlinedBuildingStorefront),

                // Set by the first code they use, so this is their first sign-in.
                TextEntry::make('email_verified_at')
                    ->label('First signed in')
                    ->dateTime()
                    ->placeholder('Never'),

                TextEntry::make('created_at')
                    ->label('Account created')
                    ->dateTime(),
            ]);
    }

    /**
     * Whether this is the account of whoever is looking at the form.
     */
    private static function isSignedInUser(?User $record): bool
    {
        return $record instanceof User && Filament::auth()->user()?->is($record) === true;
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
