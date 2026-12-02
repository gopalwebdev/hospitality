<?php

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Filament\Auth\EditProfile;
use App\Filament\Platform\Resources\Users\Pages\CreateUser;
use App\Filament\Platform\Resources\Users\Pages\EditUser;
use App\Filament\Platform\Resources\Users\Pages\ListUsers;
use App\Filament\Platform\Resources\Users\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AccountCreatedNotification;
use App\Notifications\EmailChangedNotification;
use App\Notifications\SignInCodeNotification;
use App\Policies\UserPolicy;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\CheckboxList;
use Filament\Support\Enums\Alignment;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * Sign in as the product team and walk the create page as far as the code step.
 *
 * Returns the code that was issued, read back out of the otp log the way the
 * sign-in tests do.
 *
 * @param  array<string, mixed>  $details
 * @return array{0: Testable<Component>, 1: string}
 */
function startCreatingAccount(array $details): array
{
    $readCodes = captureIssuedCodes();

    // Every account belongs somewhere: a tenant's, unless the details make
    // it the product team's.
    if (! ($details['is_admin'] ?? false) && ! array_key_exists('tenant_id', $details)) {
        $details['tenant_id'] = Tenant::factory()->create()->id;
    }

    $page = Livewire::test(CreateUser::class)
        ->fillForm($details)
        ->call('create')
        ->assertHasNoFormErrors();

    $codes = $readCodes();

    expect($codes)->toHaveCount(1);

    return [$page, $codes[0]];
}

/*
|--------------------------------------------------------------------------
| Who may reach the page
|--------------------------------------------------------------------------
*/

it('serves the accounts page to the product team', function (): void {
    $user = User::factory()->admin()->create();

    $this->actingAs($user)
        ->get('http://hospitality.test/dashboard/users')
        ->assertOk();
});

it('serves the create and edit pages to the product team, and no view page', function (): void {
    $platform = User::factory()->admin()->create();
    $other = User::factory()->create();

    $this->actingAs($platform);

    $this->get('http://hospitality.test/dashboard/users/create')->assertOk();
    $this->get("http://hospitality.test/dashboard/users/{$other->id}/edit")->assertOk();

    expect(UserResource::hasPage('view'))->toBeFalse();
});

it('keeps a tenant owner off the accounts page', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->ofTenant($tenant)->create();
    $user->assignRole(RoleEnum::Owner->value);

    $this->actingAs($user)
        ->get('http://hospitality.test/dashboard/users')
        ->assertForbidden();
});

it('hides the accounts resource from everyone but the product team', function (RoleEnum $roleEnum): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->ofTenant($tenant)->create();
    $user->assignRole($roleEnum->value);

    $this->actingAs($user);

    // user.manage is held by tenant roles, so the policy alone would let
    // Owner through. The resource is what keeps this product-team-only.
    expect(UserResource::canAccess())->toBeFalse();
})->with(RoleEnum::cases());

it('shows the accounts resource to the product team', function (): void {
    enterProductTeamPanel();

    expect(UserResource::canAccess())->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Listing every account, platform wide
|--------------------------------------------------------------------------
*/

it('lists accounts from every tenant and the platform', function (): void {
    $first = Tenant::factory()->create();
    $second = Tenant::factory()->create();

    $firstStaff = User::factory()->ofTenant($first)->create();
    $secondStaff = User::factory()->ofTenant($second)->create();

    $platform = enterProductTeamPanel();

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$firstStaff, $secondStaff, $platform]);
});

it('filters the platform-wide list down to one tenant', function (): void {
    $spice = Tenant::factory()->create();
    $other = Tenant::factory()->create();

    $spiceStaff = User::factory()->ofTenant($spice)->create();
    $otherStaff = User::factory()->ofTenant($other)->create();

    $platform = enterProductTeamPanel();

    Livewire::test(ListUsers::class)
        ->filterTable('tenant_id', $spice->id)
        ->assertCanSeeTableRecords([$spiceStaff])
        ->assertCanNotSeeTableRecords([$otherStaff, $platform]);
});

it('filters the platform-wide list by whether an account belongs to a tenant', function (): void {
    $tenant = Tenant::factory()->create();
    $staff = User::factory()->ofTenant($tenant)->create();
    $platform = enterProductTeamPanel();

    // Where an account belongs is the tenant column alone, so this splits the
    // list the same way the Tenant column reads it.
    Livewire::test(ListUsers::class)
        ->filterTable('belongs_to', 'tenant')
        ->assertCanSeeTableRecords([$staff])
        ->assertCanNotSeeTableRecords([$platform]);

    Livewire::test(ListUsers::class)
        ->filterTable('belongs_to', 'product_team')
        ->assertCanSeeTableRecords([$platform])
        ->assertCanNotSeeTableRecords([$staff]);
});

it('opens the account form with a tenant and role already chosen', function (): void {
    $tenant = Tenant::factory()->create();

    enterProductTeamPanel();

    // How CreateTenant hands a newly onboarded tenant straight on to
    // creating the owner that runs it.
    Livewire::withQueryParams([
        'tenant_id' => $tenant->id,
        'role' => RoleEnum::Owner->value,
    ])
        ->test(CreateUser::class)
        ->assertFormSet([
            'tenant_id' => $tenant->id,
            'roles' => [RoleEnum::Owner->value],
        ]);
});

it('shows an account with no tenant as belonging to the platform', function (): void {
    $platform = enterProductTeamPanel();

    expect($platform->tenant_id)->toBeNull()
        ->and($platform->belongsToProductTeam())->toBeTrue();

    Livewire::test(ListUsers::class)
        ->assertTableColumnStateSet('tenant.name', null, $platform);
});

it('shows a tenant account under its tenant', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Spice Garden']);
    $staff = User::factory()->ofTenant($tenant)->create();

    enterProductTeamPanel();

    expect($staff->belongsToProductTeam())->toBeFalse();

    Livewire::test(ListUsers::class)
        ->assertTableColumnStateSet('tenant.name', 'Spice Garden', $staff);
});

it('does not treat an account without a tenant as the product team', function (): void {
    // The trap in "null tenant means admin": an account that has not been
    // put on a roster yet has no tenant either, and must stay powerless.
    $stranded = User::factory()->create();

    expect($stranded->tenant_id)->toBeNull()
        ->and($stranded->belongsToProductTeam())->toBeTrue()
        ->and($stranded->isAdmin())->toBeFalse()
        ->and($stranded->can(PermissionEnum::UserManage->value))->toBeFalse();

    $this->actingAs($stranded)
        ->get('http://hospitality.test/dashboard/users')
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Creating an account, confirmed by one-time code
|--------------------------------------------------------------------------
*/

it('emails the admin a code instead of creating the account straight away', function (): void {
    Notification::fake();

    $platform = enterProductTeamPanel();

    [$page] = startCreatingAccount([
        'name' => 'Nadia Rao',
        'email' => 'nadia@example.com',
    ]);

    $page->assertSet('hasRequestedCode', true);

    expect(User::query()->where('email', 'nadia@example.com')->exists())->toBeFalse();

    // The code goes to the person doing the creating, not to the new account.
    Notification::assertSentTo($platform, SignInCodeNotification::class);
    Notification::assertNothingSentTo(User::factory()->make(['email' => 'nadia@example.com']));
});

it('creates the account once the right code is entered', function (): void {
    Notification::fake();

    $tenant = Tenant::factory()->create();

    enterProductTeamPanel();

    [$page, $code] = startCreatingAccount([
        'name' => 'Nadia Rao',
        'email' => 'nadia@example.com',
        'tenant_id' => $tenant->id,
        'roles' => [RoleEnum::Staff->value],
    ]);

    $page->fillForm(['confirmation_code' => $code])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = User::query()->where('email', 'nadia@example.com')->sole();

    expect($created->name)->toBe('Nadia Rao')
        ->and($created->tenant_id)->toBe($tenant->id)
        ->and($created->isAdmin())->toBeFalse()
        ->and($created->roles->pluck('name')->all())->toBe([RoleEnum::Staff->value])
        // The tenant column and the roster are written together, or the row
        // would name a tenant the account cannot actually open.
        ->and($created->tenants->pluck('id')->all())->toBe([$tenant->id]);
});

it('tells the new account that it exists', function (): void {
    Notification::fake();

    $tenant = Tenant::factory()->create();

    enterProductTeamPanel();

    [$page, $code] = startCreatingAccount([
        'name' => 'Nadia Rao',
        'email' => 'nadia@example.com',
        'tenant_id' => $tenant->id,
    ]);

    $page->fillForm(['confirmation_code' => $code])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = User::query()->where('email', 'nadia@example.com')->sole();

    Notification::assertSentTo($created, AccountCreatedNotification::class);
});

it('creates the product team with no tenant', function (): void {
    Notification::fake();

    enterProductTeamPanel();

    [$page, $code] = startCreatingAccount([
        'name' => 'Priya Menon',
        'email' => 'priya@example.com',
        'is_admin' => true,
    ]);

    $page->fillForm(['confirmation_code' => $code])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = User::query()->where('email', 'priya@example.com')->sole();

    expect($created->tenant_id)->toBeNull()
        ->and($created->isAdmin())->toBeTrue()
        ->and($created->tenants)->toBeEmpty();
});

it('refuses a wrong code and creates nothing', function (): void {
    Notification::fake();

    enterProductTeamPanel();

    [$page] = startCreatingAccount([
        'name' => 'Nadia Rao',
        'email' => 'nadia@example.com',
    ]);

    $page->fillForm(['confirmation_code' => '000000'])
        ->call('create')
        ->assertHasFormErrors(['confirmation_code']);

    expect(User::query()->where('email', 'nadia@example.com')->exists())->toBeFalse();
});

it('will not let one code create a second account', function (): void {
    Notification::fake();

    enterProductTeamPanel();

    [$page, $firstCode] = startCreatingAccount([
        'name' => 'Nadia Rao',
        'email' => 'nadia@example.com',
    ]);

    $page->fillForm(['confirmation_code' => $firstCode])
        ->call('create')
        ->assertHasNoFormErrors();

    $second = Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Second Account', 'email' => 'second@example.com', 'is_admin' => true])
        ->call('create')
        ->assertSet('hasRequestedCode', true);

    // The first code was consumed creating the first account, and issuing the
    // second retired it besides. Each creation is confirmed on its own.
    $second->fillForm(['confirmation_code' => $firstCode])
        ->call('create')
        ->assertHasFormErrors(['confirmation_code']);

    expect(User::query()->where('email', 'second@example.com')->exists())->toBeFalse();
});

it('issues a second code straight away, with no wait', function (): void {
    Notification::fake();

    enterProductTeamPanel();

    startCreatingAccount([
        'name' => 'Nadia Rao',
        'email' => 'nadia@example.com',
    ]);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Second Account', 'email' => 'second@example.com', 'is_admin' => true])
        ->call('create')
        ->assertSet('hasRequestedCode', true);
});

it('sends no code for details that would be rejected anyway', function (?string $email): void {
    Notification::fake();

    enterProductTeamPanel();

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Nadia Rao', 'email' => $email])
        ->call('create')
        ->assertHasFormErrors(['email'])
        ->assertSet('hasRequestedCode', false);

    Notification::assertNothingSent();
})->with([
    'missing' => null,
    'not an address' => 'not-an-email',
]);

it('refuses an email address that already has an account', function (): void {
    Notification::fake();

    $existing = User::factory()->create(['email' => 'taken@example.com']);

    enterProductTeamPanel();

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Nadia Rao', 'email' => $existing->email])
        ->call('create')
        ->assertHasFormErrors(['email' => 'unique'])
        ->assertSet('hasRequestedCode', false);

    Notification::assertNothingSent();
});

it('lets the details be changed before the code is entered', function (): void {
    Notification::fake();

    enterProductTeamPanel();

    [$page] = startCreatingAccount([
        'name' => 'Nadia Rao',
        'email' => 'nadia@example.com',
    ]);

    $page->call('startOver')
        ->assertSet('hasRequestedCode', false);
});

/*
|--------------------------------------------------------------------------
| Editing an account
|--------------------------------------------------------------------------
*/

it('updates an account without letting it move to another tenant', function (): void {
    $from = Tenant::factory()->create();
    $to = Tenant::factory()->create();
    $staff = User::factory()->ofTenant($from)->create();

    enterProductTeamPanel();

    // Where an account belongs is settled when it is opened: the edit form
    // has no tenant field, so a tenant submitted here is dropped and the
    // roster it would have moved to is left alone.
    Livewire::test(EditUser::class, ['record' => $staff->id])
        ->assertFormFieldDoesNotExist('tenant_id')
        ->assertFormFieldDoesNotExist('is_admin')
        ->fillForm([
            'name' => 'Renamed Person',
            'tenant_id' => $to->id,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $staff->refresh();

    expect($staff->name)->toBe('Renamed Person')
        ->and($staff->tenant_id)->toBe($from->id)
        ->and($staff->tenants->pluck('id')->all())->toBe([$from->id]);
});

it('asks a new account to belong to a tenant or the product team, never both', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateUser::class)
        ->assertFormFieldVisible('tenant_id')
        ->fillForm(['is_admin' => true])
        ->assertFormFieldHidden('tenant_id');
});

it('requires a tenant for an account that is not the product team', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Nadia Rao', 'email' => 'nadia@example.com', 'is_admin' => false, 'tenant_id' => null])
        ->call('create')
        ->assertHasFormErrors(['tenant_id' => 'required']);
});

it('refuses at the model to put a tenant\'s account on the product team', function (): void {
    $staff = User::factory()->ofTenant(Tenant::factory()->create())->create();

    // The backstop behind the disabled toggle: the product team hold every
    // permission on every tenant, so the two may never be combined however
    // the write arrives.
    expect(fn () => $staff->forceFill(['is_admin' => true])->save())
        ->toThrow(LogicException::class);
});

it('keeps the product team on the product team when the account is edited', function (): void {
    $admin = User::factory()->admin()->create();

    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $admin->id])
        ->assertFormFieldDoesNotExist('is_admin')
        ->fillForm(['name' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->refresh()->name)->toBe('Renamed')
        ->and($admin->isAdmin())->toBeTrue()
        ->and($admin->tenant_id)->toBeNull();
});

it('saves an account with nothing changed', function (): void {
    $admin = User::factory()->admin()->create();

    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $admin->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->refresh()->isAdmin())->toBeTrue();
});

it('says who each role is for beside its checkbox', function (): void {
    enterProductTeamPanel();

    Livewire::test(CreateUser::class)
        ->assertFormFieldExists('roles', fn (CheckboxList $field): bool => $field->getDescriptions()[RoleEnum::Staff->value] === RoleEnum::Staff->description());
});

it('asks for no roles once an account is on the product team', function (): void {
    enterProductTeamPanel();

    // Gate::before grants the product team everything, so a role adds nothing.
    Livewire::test(CreateUser::class)
        ->assertFormFieldVisible('roles')
        ->fillForm(['is_admin' => true])
        ->assertFormFieldHidden('roles');
});

it('heads the edit page with the account and where it belongs', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Seaview Residency']);
    $staff = User::factory()->ofTenant($tenant)->create(['name' => 'Asha Nair', 'email' => 'asha@example.com']);
    enterProductTeamPanel();

    $page = componentOf(Livewire::test(EditUser::class, ['record' => $staff->id]), EditUser::class);

    expect($page->getHeading())->toBe('Asha Nair')
        ->and($page->getSubheading())->toBe('asha@example.com · Seaview Residency');
});

it('says a product team account needs no role, rather than leaving a gap', function (): void {
    $admin = User::factory()->admin()->create();
    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $admin->id])
        ->assertFormFieldHidden('roles')
        ->assertSee('The product team hold every permission, so they need no role.');
});

it('pins save and cancel to the foot of every product team page, at its right edge', function (): void {
    $admin = User::factory()->admin()->create();
    enterProductTeamPanel();

    $page = componentOf(Livewire::test(EditUser::class, ['record' => $admin->id]), EditUser::class);

    expect($page->areFormActionsSticky())->toBeTrue()
        ->and($page->getFormActionsAlignment())->toBe(Alignment::End);
});

it('shows an account\'s status and settled details beside its form', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Seaview Residency']);
    $staff = User::factory()->ofTenant($tenant)->create(['email_verified_at' => null]);
    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $staff->id])
        ->assertFormFieldExists('is_active')
        ->assertSee('Belongs to')
        ->assertSee('Seaview Residency')
        ->assertSee('First signed in')
        ->assertSee('Never');
});

it('finds the product team by filter rather than a column of its own', function (): void {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->ofTenant(Tenant::factory()->create())->create();
    enterProductTeamPanel();

    Livewire::test(ListUsers::class)
        ->assertTableColumnDoesNotExist('is_admin')
        ->filterTable('is_admin', true)
        ->assertCanSeeTableRecords([$admin])
        ->assertCanNotSeeTableRecords([$staff]);
});

it('blocks an account from its edit page', function (): void {
    $staff = User::factory()->ofTenant(Tenant::factory()->create())->create();
    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $staff->id])
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->refresh()->is_active)->toBeFalse();
});

it('never lets anyone block their own account', function (): void {
    $me = enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $me->id])
        ->assertFormFieldDisabled('is_active')
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($me->refresh()->is_active)->toBeTrue();
});

it('changes a tenant account\'s email and tells the old address', function (): void {
    Notification::fake();
    $staff = User::factory()->ofTenant(Tenant::factory()->create())->create(['email' => 'old@example.com']);
    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $staff->id])
        ->fillForm(['email' => 'new@example.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->refresh()->email)->toBe('new@example.com');

    Notification::assertSentOnDemand(
        EmailChangedNotification::class,
        fn (EmailChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'old@example.com',
    );
});

it('lets someone change their own name but never their own email', function (): void {
    $me = enterProductTeamPanel();

    Livewire::test(EditProfile::class)
        ->assertFormFieldDisabled('email')
        ->fillForm(['name' => 'New Name', 'email' => 'mine@example.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    $me->refresh();

    expect($me->name)->toBe('New Name')
        ->and($me->email)->not->toBe('mine@example.com');
});

it('syncs roles so a permission check answers from the new set immediately', function (): void {
    $tenant = Tenant::factory()->create();
    $staff = User::factory()->ofTenant($tenant)->create();
    $staff->assignRole(RoleEnum::Staff->value);

    enterProductTeamPanel();

    // Warm Spatie's registrar cache with the old set, which is what a bare
    // pivot sync would then leave stale for the rest of the request.
    expect($staff->can(PermissionEnum::MenuManage->value))->toBeFalse();

    Livewire::test(EditUser::class, ['record' => $staff->id])
        ->fillForm(['roles' => [RoleEnum::Owner->value]])
        ->call('save')
        ->assertHasNoFormErrors();

    $staff->refresh();

    expect($staff->roles->pluck('name')->all())->toBe([RoleEnum::Owner->value])
        ->and($staff->can(PermissionEnum::MenuManage->value))->toBeTrue();
});

it('clears every role when none are chosen', function (): void {
    $staff = User::factory()->create();
    $staff->assignRole(RoleEnum::Owner->value);

    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $staff->id])
        ->fillForm(['roles' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->refresh()->roles)->toBeEmpty();
});

it('may hand out a role carrying a product team permission', function (): void {
    $staff = User::factory()->create();

    enterProductTeamPanel();

    // The one place this is allowed: a tenant panel filters these out, and
    // deciding who is the product team is exactly what this panel is for.
    Livewire::test(EditUser::class, ['record' => $staff->id])
        ->fillForm(['roles' => [RoleEnum::Owner->value]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->refresh()->roles->pluck('name')->all())->toBe([RoleEnum::Owner->value]);
});

/*
|--------------------------------------------------------------------------
| Deleting an account
|--------------------------------------------------------------------------
*/

it('deletes another account', function (): void {
    $other = User::factory()->create();

    enterProductTeamPanel();

    Livewire::test(EditUser::class, ['record' => $other->id])
        ->callAction('delete');

    expect(User::query()->whereKey($other->id)->exists())->toBeFalse();
});

it('never offers to delete your own account', function (): void {
    $platform = enterProductTeamPanel();

    // Gate::before answers the policy true for an admin before it runs, so
    // this rule has to live on the resource to bind them at all.
    expect(UserResource::canDelete($platform))->toBeFalse();

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('delete', $platform);
});

it('offers to delete somebody else', function (): void {
    $other = User::factory()->create();

    enterProductTeamPanel();

    expect(UserResource::canDelete($other))->toBeTrue();

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('delete', $other);
});

it('refuses self deletion at the policy too', function (): void {
    $platform = User::factory()->admin()->create();
    $other = User::factory()->create();

    expect($platform->can('delete', $other))->toBeTrue()
        ->and((new UserPolicy)->delete($platform, $platform))->toBeFalse();
});

it('leaves an account standing when its tenant is deleted', function (): void {
    $tenant = Tenant::factory()->create();
    $staff = User::factory()->ofTenant($tenant)->create();

    $tenant->delete();

    // The tenant column falls back to null rather than taking the account with
    // it: accounts are platform-wide and outlive any one tenant.
    expect(User::query()->whereKey($staff->id)->exists())->toBeTrue()
        ->and($staff->refresh()->tenant_id)->toBeNull()
        ->and($staff->isAdmin())->toBeFalse();
});
