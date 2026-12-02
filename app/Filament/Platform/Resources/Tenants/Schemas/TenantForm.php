<?php

namespace App\Filament\Platform\Resources\Tenants\Schemas;

use App\Enums\CountryCallingCode;
use App\Enums\Role as RoleEnum;
use App\Filament\Platform\Resources\TenantTypes\Schemas\TenantTypeForm;
use App\Filament\Schemas\RecordLayout;
use App\Models\Tenant;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        // The main column reads top to bottom in the order a tenant is set up —
        // what it is called, where it trades, how to reach it — and the aside
        // holds how it is run: its type, whether it is open, and its limits.
        return $schema
            ->columns(1)
            ->components([
                RecordLayout::make(
                    main: [
                        self::identitySection(),
                        self::addressSection(),
                        self::contactSection(),
                    ],
                    aside: [
                        self::statusSection(),
                        self::limitsSection(),
                    ],
                ),
            ]);
    }

    private static function identitySection(): Section
    {
        return Section::make('Identity')
            ->icon(Heroicon::OutlinedBuildingStorefront)
            ->compact()
            ->columns(['default' => 1, 'lg' => 2])
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->prefixIcon(Heroicon::OutlinedIdentification)
                    ->live(onBlur: true)
                    // Only while creating: the slug is the address every
                    // printed QR code points at, so renaming a tenant must
                    // never move it.
                    ->afterStateUpdated(function (?string $state, Set $set, ?Tenant $record): void {
                        if (! $record instanceof Tenant) {
                            $set('slug', Str::slug((string) $state));
                        }
                    }),

                // The slug is the tenant's subdomain, so it has to stay a valid
                // DNS label: lowercase alphanumerics and inner hyphens only.
                TextInput::make('slug')
                    ->label('Subdomain')
                    ->required()
                    ->maxLength(63)
                    ->unique(ignoreRecord: true)
                    ->rule('regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/')
                    ->prefixIcon(Heroicon::OutlinedGlobeAlt)
                    ->placeholder('seaview')
                    ->suffix(fn (): string => '.'.config()->string('app.domain'))
                    ->validationMessages([
                        'regex' => 'Use lowercase letters, numbers and hyphens only.',
                    ]),
            ]);
    }

    private static function addressSection(): Section
    {
        return Section::make('Address')
            ->icon(Heroicon::OutlinedMapPin)
            ->compact()
            ->columns(['default' => 1, 'lg' => 4])
            ->schema([
                TextInput::make('address')
                    ->required()
                    ->maxLength(255)
                    ->prefixIcon(Heroicon::OutlinedMapPin)
                    ->columnSpan(['lg' => 3]),

                TextInput::make('pincode')
                    ->label('Pincode')
                    ->required()
                    ->maxLength(16)
                    ->prefixIcon(Heroicon::OutlinedHashtag)
                    ->inputMode('numeric'),
            ]);
    }

    /**
     * The platform's own record of how to reach whoever runs this tenant,
     * never shown to guests: what guests see is on the tenant's own settings
     * page, which the tenant edits itself.
     */
    private static function contactSection(): Section
    {
        return Section::make('Platform contact')
            ->icon(Heroicon::OutlinedPhone)
            ->compact()
            ->columns(['default' => 1, 'lg' => 2])
            ->schema([
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->maxLength(255)
                    ->prefixIcon(Heroicon::OutlinedEnvelope),

                // A landline, typed as it is dialled, so free text rather than
                // a code and a number.
                TextInput::make('telephone')
                    ->label('Telephone')
                    ->tel()
                    ->maxLength(32)
                    ->placeholder('044 2345 6789')
                    ->prefixIcon(Heroicon::OutlinedPhoneArrowUpRight),

                self::phone('phone', 'phone_country_code', 'Mobile number', isRequired: true),
                self::phone('secondary_phone', 'secondary_phone_country_code', 'Secondary mobile number', isRequired: false),
            ]);
    }

    /**
     * What kind of business it is, and whether its storefront is up.
     */
    private static function statusSection(): Section
    {
        return Section::make('Status')
            ->icon(Heroicon::OutlinedSignal)
            ->compact()
            ->schema([
                Toggle::make('is_active')
                    ->label('Open for business')
                    ->default(true)
                    ->onIcon(Heroicon::Check)
                    ->offIcon(Heroicon::XMark)
                    ->onColor('success')
                    ->offColor('gray'),

                // Optional. A type decides which kinds of location the tenant
                // is offered; a tenant with none is offered all. A new type can
                // be added from here without leaving.
                Select::make('tenant_type_id')
                    ->label('Type')
                    ->relationship('tenantType', 'name')
                    ->placeholder('No type')
                    ->prefixIcon(Heroicon::OutlinedTag)
                    ->preload()
                    ->searchable()
                    ->native(false)
                    ->createOptionForm(TenantTypeForm::components())
                    ->createOptionModalHeading('New tenant type'),
            ]);
    }

    /**
     * How many accounts may hold each role here. The product team set these;
     * a tenant cannot raise its own.
     */
    private static function limitsSection(): Section
    {
        return Section::make('Limits')
            ->icon(Heroicon::OutlinedUserGroup)
            ->compact()
            ->schema([
                TextInput::make('max_owners')
                    ->label('Max owners')
                    ->prefixIcon(Heroicon::OutlinedShieldCheck)
                    ->suffix('accounts')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(fn (): int => config()->integer('tenants.default_max_owners'))
                    ->required()
                    ->rule(fn (?Tenant $record): Closure => self::notBelowCurrentHolders($record, RoleEnum::Owner)),

                TextInput::make('max_staff')
                    ->label('Max staff')
                    ->prefixIcon(Heroicon::OutlinedUsers)
                    ->suffix('accounts')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(fn (): int => config()->integer('tenants.default_max_staff'))
                    ->required()
                    ->rule(fn (?Tenant $record): Closure => self::notBelowCurrentHolders($record, RoleEnum::Staff)),
            ]);
    }

    /**
     * A calling code and a number, side by side where there is room.
     *
     * Only India is served for now, so the code defaults to it and the number
     * is told how many digits to expect by its placeholder. A secondary code
     * with no number behind it says nothing, so it is stored only while there
     * is one.
     */
    private static function phone(string $number, string $code, string $label, bool $isRequired): Grid
    {
        $digits = CountryCallingCode::India->mobileNumberLength();

        $codeField = Select::make($code)
            ->label('Code')
            ->options(CountryCallingCode::options())
            ->default(CountryCallingCode::India->value)
            ->selectablePlaceholder(false)
            ->native(false)
            ->columnSpan(['lg' => 2]);

        $codeField = $isRequired
            ? $codeField->required()
            : $codeField
                // A record saved without a secondary number has no code;
                // show India rather than an empty select.
                ->afterStateHydrated(function (Select $component, ?string $state): void {
                    if (blank($state)) {
                        $component->state(CountryCallingCode::India->value);
                    }
                })
                ->requiredWith($number)
                ->dehydrateStateUsing(fn (?string $state, Get $get): ?string => filled($get($number)) ? $state : null);

        return Grid::make(['default' => 1, 'lg' => 5])
            ->schema([
                $codeField,

                TextInput::make($number)
                    ->label($label)
                    ->tel()
                    ->required($isRequired)
                    ->prefixIcon(Heroicon::OutlinedDevicePhoneMobile)
                    ->placeholder(str_repeat('0', $digits))
                    ->rule('digits:'.$digits)
                    ->maxLength(CountryCallingCode::longestMobileNumberLength())
                    ->columnSpan(['lg' => 3]),
            ]);
    }

    /**
     * Refuse a limit lower than the roster it would already break.
     *
     * A tenant with 3 staff may not be dropped to a limit of 2 — the panel
     * says how many to remove first rather than silently locking the extra
     * ones out of a role they still hold. $record is null while creating,
     * where a fresh tenant has no roster yet to break.
     */
    private static function notBelowCurrentHolders(?Tenant $record, RoleEnum $role): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record, $role): void {
            if (! $record instanceof Tenant) {
                return;
            }

            $current = $record->roleHolderCount($role);
            $limit = is_numeric($value) ? (int) $value : 0;

            if ($current <= $limit) {
                return;
            }

            $noun = $role === RoleEnum::Owner
                ? ($current === 1 ? 'owner' : 'owners')
                : ($current === 1 ? 'staff member' : 'staff members');

            $fail(sprintf(
                'This tenant has %d %s. Remove %d before lowering the limit to %d.',
                $current,
                $noun,
                $current - $limit,
                $limit,
            ));
        };
    }
}
