<?php

use App\Enums\LocationKind;
use App\Enums\Role;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Platform\Resources\TenantTypes\Pages\ManageTenantTypes;
use App\Filament\Platform\Resources\TenantTypes\TenantTypeResource;
use App\Models\Tenant;
use App\Models\TenantType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/*
|--------------------------------------------------------------------------
| Tenant types are the product team's, like the tenants themselves
|--------------------------------------------------------------------------
*/

it('refuses tenant types to every tenant role', function (Role $role): void {
    $user = User::factory()->create();
    $user->assignRole($role->value);
    $type = TenantType::factory()->create();

    expect($user->can('viewAny', TenantType::class))->toBeFalse()
        ->and($user->can('create', TenantType::class))->toBeFalse()
        ->and($user->can('update', $type))->toBeFalse()
        ->and($user->can('delete', $type))->toBeFalse();
})->with(Role::cases());

it('serves the tenant types page to the product team', function (): void {
    $user = User::factory()->admin()->create();

    $this->actingAs($user)
        ->get('http://hospitality.test/dashboard/tenant-types')
        ->assertOk();
});

/*
|--------------------------------------------------------------------------
| Creating, editing and listing
|--------------------------------------------------------------------------
*/

it('creates a tenant type with the locations it offers', function (): void {
    enterProductTeamPanel();

    Livewire::test(ManageTenantTypes::class)
        ->callAction('create', [
            'name' => 'Resort',
            'location_kinds' => [LocationKind::Room->value, LocationKind::Area->value],
            'default_location_kind' => LocationKind::Room->value,
        ])
        ->assertHasNoActionErrors();

    $type = TenantType::query()->where('name', 'Resort')->sole();

    expect($type->location_kinds->all())->toBe([LocationKind::Room, LocationKind::Area])
        ->and($type->default_location_kind)->toBe(LocationKind::Room);
});

it('requires a name and at least one kind of location', function (): void {
    enterProductTeamPanel();

    Livewire::test(ManageTenantTypes::class)
        ->callAction('create', ['name' => null, 'location_kinds' => []])
        ->assertHasActionErrors(['name' => 'required', 'location_kinds' => 'required']);
});

it('refuses a name another type already has', function (): void {
    TenantType::factory()->hotel()->create();
    enterProductTeamPanel();

    Livewire::test(ManageTenantTypes::class)
        ->callAction('create', ['name' => 'Hotel', 'location_kinds' => [LocationKind::Room->value]])
        ->assertHasActionErrors(['name' => 'unique']);
});

it('refuses a default the type does not offer', function (): void {
    enterProductTeamPanel();

    Livewire::test(ManageTenantTypes::class)
        ->callAction('create', [
            'name' => 'Cafe',
            'location_kinds' => [LocationKind::Table->value],
            'default_location_kind' => LocationKind::Room->value,
        ])
        ->assertHasActionErrors(['default_location_kind']);
});

it('edits a tenant type', function (): void {
    $type = TenantType::factory()->hotel()->create();
    enterProductTeamPanel();

    Livewire::test(ManageTenantTypes::class)
        ->callAction(TestAction::make('edit')->table($type), [
            'name' => 'Guest house',
            'location_kinds' => [LocationKind::Room->value],
            'default_location_kind' => null,
        ])
        ->assertHasNoActionErrors();

    $type->refresh();

    expect($type->name)->toBe('Guest house')
        ->and($type->location_kinds->all())->toBe([LocationKind::Room])
        ->and($type->default_location_kind)->toBeNull();
});

it('shows how many tenants are of each type', function (): void {
    $hotel = TenantType::factory()->hotel()->create();
    $unused = TenantType::factory()->restaurant()->create();
    Tenant::factory()->count(2)->ofType($hotel)->create();
    enterProductTeamPanel();

    Livewire::test(ManageTenantTypes::class)
        ->assertTableColumnStateSet('tenants_count', 2, $hotel)
        ->assertTableColumnStateSet('tenants_count', 0, $unused);
});

/*
|--------------------------------------------------------------------------
| A type in use may not be deleted
|--------------------------------------------------------------------------
|
| Refused on the page, by the observer, and by the foreign key, so a tenant
| never loses its type out from under it.
|
*/

it('deletes a type no tenant is of', function (): void {
    $type = TenantType::factory()->create();
    enterProductTeamPanel();

    Livewire::test(ManageTenantTypes::class)
        ->callAction(TestAction::make('delete')->table($type));

    expect(TenantType::query()->whereKey($type->id)->exists())->toBeFalse();
});

it('refuses to delete a type a tenant is of, and says why', function (): void {
    $type = TenantType::factory()->hotel()->create();
    Tenant::factory()->ofType($type)->create();
    enterProductTeamPanel();

    $type->loadCount('tenants');

    expect(TenantTypeResource::canDelete($type))->toBeFalse()
        ->and($type->undeletableReason())->toBe('1 tenant is this type. Change their type before deleting it.');

    Livewire::test(ManageTenantTypes::class)
        ->assertActionDisabled(TestAction::make('delete')->table($type));

    expect(TenantType::query()->whereKey($type->id)->exists())->toBeTrue();
});

it('refuses to delete a type in use from anywhere', function (): void {
    $type = TenantType::factory()->create();
    Tenant::factory()->ofType($type)->create();

    expect(fn () => $type->delete())
        ->toThrow(LogicException::class, 'A tenant type linked to a tenant may not be deleted.');
});

it('lists users and tenants first, then access control, then configuration', function (): void {
    enterProductTeamPanel();

    $labels = collect(Filament::getNavigation())
        ->map(fn (NavigationGroup $group): array => [
            $group->getLabel(),
            collect($group->getItems())->map(fn (NavigationItem $item): string => (string) $item->getLabel())->all(),
        ])
        ->values()
        ->all();

    expect($labels)->toBe([
        [null, ['Dashboard', 'Users', 'Tenants']],
        ['Access control', ['Roles', 'Permissions']],
        ['Configuration', ['Tenant Types']],
    ]);
});

/*
|--------------------------------------------------------------------------
| The user menu draws its avatar locally
|--------------------------------------------------------------------------
*/

it('draws an avatar as an inline image the content security policy allows', function (): void {
    $user = User::factory()->create(['name' => 'Asha Nair']);

    $url = (new InitialsAvatarProvider)->get($user);

    expect($url)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(str($url)->after('base64,')->toString()))->toContain('>AN</text>');
});
