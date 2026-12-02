<?php

namespace App\Filament\Tenant\Auth;

use App\Enums\FilamentPanel;
use App\Filament\Auth\OtpLogin;
use App\Models\Tenant;
use App\Models\User;
use Livewire\Attributes\Locked;

/**
 * Sign-in for a single tenant's panel, served from its subdomain.
 *
 * A code goes only to an account on **this** tenant's roster — the tenant the
 * subdomain names — or to the product team, who reach every tenant's panel
 * from the platform's "Open dashboard". An account of another tenant is told
 * there is no account here, before any code is sent: one email belongs to one
 * tenant only.
 */
class Login extends OtpLogin
{
    /**
     * The tenant the subdomain names, read once when the page opens: the
     * Livewire requests that follow carry no subdomain route of their own.
     */
    #[Locked]
    public ?int $tenantId = null;

    /**
     * Livewire hands a page its route parameters by name, so the subdomain's
     * `{tenant}` arrives here — as its slug, or already bound.
     */
    public function mount(Tenant|string|null $tenant = null): void
    {
        parent::mount();

        $tenant ??= request()->route('tenant');

        $this->tenantId = match (true) {
            $tenant instanceof Tenant => $tenant->id,
            is_string($tenant) => Tenant::query()->where('slug', $tenant)->first(['id'])?->id,
            default => null,
        };
    }

    protected function panel(): FilamentPanel
    {
        return FilamentPanel::Tenant;
    }

    protected function mayUseThisPanel(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->tenantId !== null && $user->tenants()->whereKey($this->tenantId)->exists();
    }
}
