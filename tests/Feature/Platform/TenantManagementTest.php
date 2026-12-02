<?php

use App\Enums\CountryCallingCode;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Platform\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Platform\Resources\Tenants\Pages\EditTenant;
use App\Filament\Platform\Resources\Tenants\Pages\ListTenants;
use App\Filament\Platform\Resources\Tenants\RelationManagers\UsersRelationManager;
use App\Filament\Platform\Resources\Tenants\TenantResource;
use App\Filament\Platform\Resources\Users\UserResource;
use App\Models\Tenant;
use App\Models\TenantType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Livewire;

/**
 * A page's subheading as the reader sees it, with any link markup taken off.
 */
function subheadingText(string|Htmlable|null $subheading): string
{
    return $subheading instanceof Htmlable ? strip_tags($subheading->toHtml()) : (string) $subheading;
}

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/*
|--------------------------------------------------------------------------
| Who may manage tenants
|--------------------------------------------------------------------------
|
| tenant.manage is granted to no role, so the roster of tenants is
| the product team's alone. These check the policy directly, so a failure names
| the rule rather than a status code.
|
*/

it('lets the product team manage tenants', function (): void {
    $user = User::factory()->admin()->create();
    $tenant = Tenant::factory()->create();

    expect($user->can('viewAny', Tenant::class))->toBeTrue()
        ->and($user->can('create', Tenant::class))->toBeTrue()
        ->and($user->can('update', $tenant))->toBeTrue()
        ->and($user->can('delete', $tenant))->toBeTrue();
});

it('refuses tenant management to every tenant role', function (Role $role): void {
    $user = User::factory()->create();
    $user->assignRole($role->value);
    $tenant = Tenant::factory()->create();

    expect($user->can('viewAny', Tenant::class))->toBeFalse()
        ->and($user->can('create', Tenant::class))->toBeFalse()
        ->and($user->can('update', $tenant))->toBeFalse()
        ->and($user->can('delete', $tenant))->toBeFalse();
})->with(Role::cases());

it('keeps a tenant owner out of the tenants page', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();
    $user->tenants()->attach($tenant);
    $user->assignRole(Role::Owner->value);

    $this->actingAs($user)
        ->get('http://hospitality.test/dashboard/tenants')
        ->assertForbidden();
});

it('serves the tenants page to the product team', function (): void {
    $user = User::factory()->admin()->create();

    $this->actingAs($user)
        ->get('http://hospitality.test/dashboard/tenants')
        ->assertOk();
});

it('hides the tenants module from anyone without the permission', function (): void {
    $user = User::factory()->create();
    $user->assignRole(Role::Owner->value);

    $this->actingAs($user);

    expect(TenantResource::canViewAny())->toBeFalse()
        ->and($user->can(Permission::TenantManage->value))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Creating
|--------------------------------------------------------------------------
*/

it('creates a tenant with its address and contact details', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Spice Garden',
            'tenant_type_id' => ($restaurant = TenantType::factory()->restaurant()->create())->id,
            'slug' => 'spice',
            'address' => '12 Mount Road, Chennai',
            'pincode' => '600002',
            'email' => 'owner@spice.example.com',
            'phone_country_code' => CountryCallingCode::India->value,
            'phone' => '9876543210',
            'secondary_phone_country_code' => CountryCallingCode::India->value,
            'secondary_phone' => '9876543211',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tenant = Tenant::query()->where('slug', 'spice')->sole();

    expect($tenant->name)->toBe('Spice Garden')
        ->and($tenant->tenant_type_id)->toBe($restaurant->id)
        ->and($tenant->address)->toBe('12 Mount Road, Chennai')
        ->and($tenant->pincode)->toBe('600002')
        ->and($tenant->email)->toBe('owner@spice.example.com')
        ->and($tenant->phone_country_code)->toBe(CountryCallingCode::India)
        ->and($tenant->phone)->toBe('9876543210')
        ->and($tenant->secondary_phone_country_code)->toBe(CountryCallingCode::India)
        ->and($tenant->secondary_phone)->toBe('9876543211')
        ->and($tenant->is_active)->toBeTrue();
});

it('creates a tenant without the optional contact details', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Harbour View',
            'slug' => 'harbour',
            'address' => '3 Beach Road, Chennai',
            'pincode' => '600001',
            'phone' => '9000000000',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tenant = Tenant::query()->where('slug', 'harbour')->sole();

    expect($tenant->tenant_type_id)->toBeNull()
        ->and($tenant->email)->toBeNull()
        ->and($tenant->secondary_phone)->toBeNull()
        // A country code with no number behind it is not kept.
        ->and($tenant->secondary_phone_country_code)->toBeNull()
        ->and($tenant->phone_country_code)->toBe(CountryCallingCode::India);
});

it('creates a tenant without a type', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Northside',
            'tenant_type_id' => null,
            'slug' => 'northside',
            'address' => '1 Anna Salai, Chennai',
            'pincode' => '600002',
            'phone' => '9000000001',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Tenant::query()->where('slug', 'northside')->sole()->tenant_type_id)->toBeNull();
});

it('suggests a subdomain from the name', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm(['name' => 'Spice Garden'])
        ->assertFormSet(['slug' => 'spice-garden']);
});

it('shows India as the secondary code of a tenant saved without a secondary number', function (): void {
    $tenant = Tenant::factory()->create(['secondary_phone' => null, 'secondary_phone_country_code' => null]);
    enterProductTeamPanel();

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->assertFormSet(['secondary_phone_country_code' => CountryCallingCode::India->value])
        ->call('save')
        ->assertHasNoFormErrors();

    // Still not stored: a code with no number behind it says nothing.
    expect($tenant->refresh()->secondary_phone_country_code)->toBeNull();
});

it('never moves the subdomain when a tenant is renamed', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'seaview']);
    enterProductTeamPanel();

    // Printed QR codes point at the subdomain, so a rename must leave it.
    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm(['name' => 'Seaview Grand'])
        ->assertFormSet(['slug' => 'seaview'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->refresh()->slug)->toBe('seaview');
});

/*
|--------------------------------------------------------------------------
| Validation
|--------------------------------------------------------------------------
*/

it('requires everything a tenant cannot trade without', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => null,
            'slug' => null,
            'address' => null,
            'pincode' => null,
            'phone' => null,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'name' => 'required',
            'slug' => 'required',
            'address' => 'required',
            'pincode' => 'required',
            'phone' => 'required',
        ]);

    expect(Tenant::query()->count())->toBe(0);
});

it('refuses a type that does not exist', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Corner Cafe',
            'tenant_type_id' => 999999,
            'slug' => 'corner',
            'address' => '3 Beach Road, Chennai',
            'pincode' => '600001',
            'phone' => '9000000000',
        ])
        ->call('create')
        ->assertHasFormErrors(['tenant_type_id']);

    expect(Tenant::query()->count())->toBe(0);
});

it('refuses a subdomain that is not a valid DNS label', function (string $slug): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Spice Garden',
            'slug' => $slug,
            'address' => '12 Mount Road',
            'pincode' => '600002',
            'phone' => '9876543210',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    expect(Tenant::query()->count())->toBe(0);
})->with([
    'uppercase' => 'Spice',
    'underscored' => 'spice_garden',
    'leading hyphen' => '-spice',
    'trailing hyphen' => 'spice-',
    'dotted' => 'spice.garden',
]);

it('refuses a subdomain another tenant already serves', function (): void {
    Tenant::factory()->create(['slug' => 'spice']);
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Spice Garden Two',
            'slug' => 'spice',
            'address' => '12 Mount Road',
            'pincode' => '600002',
            'phone' => '9876543210',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'unique']);
});

it('refuses an address that is not an email address', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Spice Garden',
            'slug' => 'spice',
            'address' => '12 Mount Road',
            'pincode' => '600002',
            'phone' => '9876543210',
            'email' => 'not-an-address',
        ])
        ->call('create')
        ->assertHasFormErrors(['email' => 'email']);
});

it('refuses a mobile number that is not ten digits', function (string $phone): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Spice Garden',
            'slug' => 'spice',
            'address' => '12 Mount Road',
            'pincode' => '600002',
            'phone' => $phone,
        ])
        ->call('create')
        ->assertHasFormErrors(['phone']);

    expect(Tenant::query()->count())->toBe(0);
})->with([
    'too short' => '987654321',
    'too long' => '98765432101',
    'with the country code' => '919876543210',
    'punctuated' => '98765 43210',
    'not digits' => 'nine one two',
]);

it('requires a country code for a secondary number', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Spice Garden',
            'slug' => 'spice',
            'address' => '12 Mount Road',
            'pincode' => '600002',
            'phone' => '9876543210',
            'secondary_phone_country_code' => null,
            'secondary_phone' => '9876543211',
        ])
        ->call('create')
        ->assertHasFormErrors(['secondary_phone_country_code']);
});

it('writes a number back out with its country code', function (): void {
    $tenant = Tenant::factory()->create([
        'phone_country_code' => CountryCallingCode::India,
        'phone' => '9876543210',
        'secondary_phone_country_code' => null,
        'secondary_phone' => null,
    ]);

    expect($tenant->dialablePhone())->toBe('+91 9876543210')
        ->and($tenant->dialableSecondaryPhone())->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Reading, updating and deleting
|--------------------------------------------------------------------------
*/

it('lists every tenant on the platform', function (): void {
    $tenants = Tenant::factory()->count(3)->create();
    enterProductTeamPanel();

    Livewire::test(ListTenants::class)
        ->assertCanSeeTableRecords($tenants);
});

it('shows what kind of business each tenant is, and filters on it', function (): void {
    $hotel = TenantType::factory()->hotel()->create();
    $ofOneType = Tenant::factory()->ofType($hotel)->create();
    $ofTheOther = Tenant::factory()->ofType(TenantType::factory()->restaurant()->create())->create();
    enterProductTeamPanel();

    Livewire::test(ListTenants::class)
        ->assertTableColumnStateSet('tenantType.name', 'Hotel', $ofOneType)
        ->assertTableColumnStateSet('tenantType.name', 'Restaurant', $ofTheOther)
        ->filterTable('tenant_type_id', $hotel->id)
        ->assertCanSeeTableRecords([$ofOneType])
        ->assertCanNotSeeTableRecords([$ofTheOther]);
});

it("links straight to a tenant's own panel sign-in, now that the tenant menu is off", function (): void {
    $tenant = Tenant::factory()->create(['slug' => 't1']);
    enterProductTeamPanel();

    Livewire::test(ListTenants::class)
        ->assertTableActionHasUrl('openPanel', $tenant->signInUrl(), $tenant);
});

it('leaves the link to another host as a real browser visit', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 't1']);
    enterProductTeamPanel();

    // Both panels run ->spa(), which puts wire:navigate on links inside a
    // panel. A tenant's own panel is on its subdomain, and a Livewire visit
    // cannot cross an origin — Filament compares the host and leaves this one
    // alone, which is why no spaUrlExceptions() is needed.
    $html = Livewire::test(ListTenants::class)->html();

    $link = str($html)->after($tenant->signInUrl())->before('>')->toString();

    expect($link)->not->toContain('wire:navigate');
});

it('updates a tenant', function (): void {
    $tenant = Tenant::factory()->create(['phone' => '9000000000']);
    enterProductTeamPanel();

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm([
            'name' => 'Renamed',
            'phone' => '9111111111',
            'is_active' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->refresh()->name)->toBe('Renamed')
        ->and($tenant->phone)->toBe('9111111111')
        ->and($tenant->is_active)->toBeFalse();
});

it('changes what kind of business a tenant is after it was onboarded', function (): void {
    $tenant = Tenant::factory()->ofType(TenantType::factory()->restaurant()->create())->create();
    $hotel = TenantType::factory()->hotel()->create();
    enterProductTeamPanel();

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm(['tenant_type_id' => $hotel->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->refresh()->tenant_type_id)->toBe($hotel->id);
});

it('deletes a tenant', function (): void {
    $tenant = Tenant::factory()->create();
    enterProductTeamPanel();

    Livewire::test(ListTenants::class)
        ->callTableAction('delete', $tenant);

    expect(Tenant::query()->whereKey($tenant->id)->exists())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Role limits
|--------------------------------------------------------------------------
|
| How many accounts may hold the owner and staff roles is set here, per
| tenant — see Tenant::roleLimit() and
| App\Actions\Tenants\EnsureRoleFitsWithinLimit, which enforces it
| whenever a role is actually granted.
|
*/

it('sends a newly created tenant straight on to creating its owner', function (): void {
    enterProductTeamPanel();

    // A tenant with nobody on its roster cannot be opened by anyone, so
    // creating one leads into the account form rather than back to the list —
    // with the tenant and the role it needs already chosen.
    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'Corner Cafe',
            'slug' => 'corner',
            'address' => '3 Beach Road, Chennai',
            'pincode' => '600001',
            'phone' => '9000000000',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(UserResource::getUrl('create', [
            'tenant_id' => Tenant::query()->where('slug', 'corner')->value('id'),
            'role' => Role::Owner->value,
        ]));
});

it('serves the tenant edit page with its roster attached', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'spice']);
    User::factory()->ofTenant($tenant)->create();

    // The roster itself is a lazily loaded Livewire component, so its rows are
    // not in this response — what this pins is that registering it has not
    // broken the page it hangs under. Its contents are covered below.
    $this->actingAs(User::factory()->admin()->create())
        ->get(TenantResource::getUrl('edit', ['record' => $tenant]))
        ->assertOk();

    expect(TenantResource::getRelations())->toContain(UsersRelationManager::class);
});

it('lists the roster under the tenant\'s own record', function (): void {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();

    $onTheRoster = User::factory()->ofTenant($tenant)->create();
    $elsewhere = User::factory()->ofTenant($other)->create();

    enterProductTeamPanel();

    Livewire::test(UsersRelationManager::class, [
        'ownerRecord' => $tenant,
        'pageClass' => EditTenant::class,
    ])
        ->assertCanSeeTableRecords([$onTheRoster])
        ->assertCanNotSeeTableRecords([$elsewhere]);
});

it('sets a tenant\'s owner and staff limits', function (): void {
    $tenant = Tenant::factory()->create();
    enterProductTeamPanel();

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm(['max_owners' => 2, 'max_staff' => 10])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->refresh()->max_owners)->toBe(2)
        ->and($tenant->max_staff)->toBe(10);
});

it('refuses to lower a limit below the roster it would already break', function (): void {
    $tenant = Tenant::factory()->create(['max_staff' => 5]);

    User::factory()->count(3)->create()->each(function (User $member) use ($tenant): void {
        $member->tenants()->attach($tenant);
        $member->assignRole(Role::Staff->value);
    });

    enterProductTeamPanel();

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm(['max_staff' => 2])
        ->call('save')
        ->assertHasFormErrors(['max_staff']);

    expect($tenant->refresh()->max_staff)->toBe(5);
});

it('allows lowering a limit down to exactly the current roster', function (): void {
    $tenant = Tenant::factory()->create(['max_staff' => 5]);

    User::factory()->count(3)->create()->each(function (User $member) use ($tenant): void {
        $member->tenants()->attach($tenant);
        $member->assignRole(Role::Staff->value);
    });

    enterProductTeamPanel();

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm(['max_staff' => 3])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->refresh()->max_staff)->toBe(3);
});

/*
|--------------------------------------------------------------------------
| The tenant's own page
|--------------------------------------------------------------------------
|
| The edit page says whose it is, offers the two things an admin does from
| it as icon buttons, and shows the roster in a form that reads on a phone.
|
*/

it('names the tenant it is editing, with where it is served and what state it is in', function (bool $isActive, string $state): void {
    $tenant = Tenant::factory()->create([
        'name' => 'Seaview Residency',
        'slug' => 'seaview',
        'tenant_type_id' => TenantType::factory()->hotel()->create()->id,
        'is_active' => $isActive,
    ]);
    enterProductTeamPanel();

    $page = componentOf(Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()]), EditTenant::class);

    expect($page->getHeading())->toBe('Seaview Residency')
        ->and(subheadingText($page->getSubheading()))->toBe('seaview.'.config()->string('app.domain').' · Hotel · '.$state);
})->with([
    'open' => [true, 'Open for business'],
    'switched off' => [false, 'Storefront offline'],
]);

it('keeps an optional telephone for the tenant', function (): void {
    $tenant = Tenant::factory()->create();
    enterProductTeamPanel();

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm(['telephone' => '044 2345 6789'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->refresh()->telephone)->toBe('044 2345 6789');

    Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->fillForm(['telephone' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->refresh()->telephone)->toBeNull();
});

it('shows each roster member\'s role, status, first sign-in and when they were added', function (): void {
    $tenant = Tenant::factory()->create();
    $blocked = User::factory()->ofTenant($tenant)->blocked()->create(['email_verified_at' => null]);
    enterProductTeamPanel();

    Livewire::test(UsersRelationManager::class, ['ownerRecord' => $tenant, 'pageClass' => EditTenant::class])
        ->assertTableColumnExists('roles.name')
        ->assertTableColumnFormattedStateSet('is_active', 'Blocked', $blocked)
        ->assertTableColumnExists('email_verified_at')
        ->assertTableColumnExists('created_at')
        ->assertTableColumnDoesNotExist('tenant_id');
});

it('keeps the tenant page free of header buttons, linking the site from its summary', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'seaview']);
    enterProductTeamPanel();

    // Opening the dashboard and deleting live on the tenant's row instead.
    $page = Livewire::test(EditTenant::class, ['record' => $tenant->getRouteKey()])
        ->assertActionDoesNotExist('delete')
        ->assertActionDoesNotExist('openDashboard');

    $subheading = componentOf($page, EditTenant::class)->getSubheading();

    expect($subheading)->toBeInstanceOf(Htmlable::class)
        ->and($subheading instanceof Htmlable ? $subheading->toHtml() : '')->toContain('href="'.$tenant->storefrontUrl().'" target="_blank"');

    Livewire::test(ListTenants::class)
        ->assertTableActionHasUrl('openPanel', $tenant->signInUrl(), $tenant)
        ->assertTableActionVisible('delete', $tenant);
});

it('shows a roster member\'s email under their name and finds them by it', function (): void {
    $tenant = Tenant::factory()->create();
    $member = User::factory()->ofTenant($tenant)->create(['name' => 'Asha Menon', 'email' => 'asha@seaview.example.com']);
    $colleague = User::factory()->ofTenant($tenant)->create(['name' => 'Ravi Kumar', 'email' => 'ravi@seaview.example.com']);

    enterProductTeamPanel();

    Livewire::test(UsersRelationManager::class, [
        'ownerRecord' => $tenant,
        'pageClass' => EditTenant::class,
    ])
        ->assertSee('asha@seaview.example.com')
        ->searchTable('asha@seaview')
        ->assertCanSeeTableRecords([$member])
        ->assertCanNotSeeTableRecords([$colleague]);
});

it('opens a roster member\'s account from anywhere on their row', function (): void {
    $tenant = Tenant::factory()->create();
    $member = User::factory()->ofTenant($tenant)->create();

    enterProductTeamPanel();

    $table = tableOf(Livewire::test(UsersRelationManager::class, [
        'ownerRecord' => $tenant,
        'pageClass' => EditTenant::class,
    ]));

    expect($table->getRecordUrl($member))->toBe(UserResource::getUrl('edit', ['record' => $member]));
});
