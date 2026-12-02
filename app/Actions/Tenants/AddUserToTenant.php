<?php

namespace App\Actions\Tenants;

use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;

/**
 * Open an account on a tenant's roster.
 *
 * One email belongs to one tenant only (project owner, 2026-12-02): an address
 * that already has an account — at this tenant, another one, or the product
 * team — is refused rather than joined, because an account on two rosters is
 * one person whose roles and sign-in another tenant's owner could change.
 * UserForm refuses it first; this is the backstop for anything that goes
 * around the form.
 */
class AddUserToTenant
{
    public function __construct(private readonly SetTenantUserRoles $setRoles) {}

    /**
     * @param  list<string>  $roleNames
     *
     * @throws ValidationException when the address already has an account
     */
    public function __invoke(Tenant $tenant, string $name, string $email, array $roleNames = []): User
    {
        // Accounts are platform-wide, so this looks past the panel's tenant
        // scope: the address may have an account at another tenant.
        $isTaken = User::query()
            ->withoutGlobalScope(Filament::getTenancyScopeName())
            ->withEmail($email)
            ->exists();

        throw_if($isTaken, ValidationException::withMessages([
            'email' => 'This email address already has an account.',
        ]));

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'tenant_id' => $tenant->getKey(),
        ]);

        $tenant->users()->syncWithoutDetaching([$user->getKey()]);

        ($this->setRoles)($user->refresh(), $roleNames);

        // Already fresh: syncing roles resets the relation it changed, and a
        // second refresh would only read the same row again.
        return $user;
    }
}
