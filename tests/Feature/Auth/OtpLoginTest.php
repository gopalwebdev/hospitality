<?php

use App\Enums\FilamentPanel;
use App\Enums\Role;
use App\Filament\Platform\Auth\Login as PlatformLogin;
use App\Filament\Tenant\Auth\Login as TenantLogin;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    captureIssuedCodes();
});

/**
 * A member of the product team, who may use the platform panel.
 */
function platformAdmin(): User
{
    return User::factory()->admin()->create();
}

/**
 * A tenant administrator, who may use only their own tenant panel.
 */
function tenantOwner(Tenant $tenant): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::Owner->value);
    $user->tenants()->attach($tenant);

    return $user;
}

/**
 * Each panel's sign-in page, with an account that may use it.
 *
 * Bound: the account is made when the test runs, after beforeEach() has
 * seeded the roles, and making it puts that panel in charge.
 */
/**
 * What a sign-in page is opened with: a tenant's names its subdomain, as the
 * route would hand it over. Every tenant page in this file is on `t1`.
 *
 * @return array<string, string>
 */
function signInPageParameters(string $page): array
{
    return $page === TenantLogin::class ? ['tenant' => 't1'] : [];
}

dataset('sign-in pages', [
    'product team panel' => [PlatformLogin::class, function (): User {
        Filament::setCurrentPanel(FilamentPanel::Platform->value);

        return platformAdmin();
    }],
    'tenant panel' => [TenantLogin::class, function (): User {
        Filament::setCurrentPanel(FilamentPanel::Tenant->value);

        return tenantOwner(Tenant::factory()->create(['slug' => 't1']));
    }],
]);

/*
|--------------------------------------------------------------------------
| Moving from asking for a code to entering it
|--------------------------------------------------------------------------
|
| Both steps are one Livewire component, and the content schema is built
| before the action that moves between them runs. Anything the form resolves
| eagerly therefore describes the step that has just been left, which is how
| the page came to show "Email me a code" while asking for the code.
|
*/

it('asks for an address before it asks for a code', function (string $page, User $user): void {
    Livewire::test($page, signInPageParameters($page))
        ->assertSee('Welcome back')
        ->assertSee('Continue')
        ->assertDontSee('Resend code')
        ->assertDontSee('Use a different email');
})->with('sign-in pages');

it('asks for the code, naming the address it went to, once a code is out', function (string $page, User $user): void {
    Livewire::test($page, signInPageParameters($page))
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSee('Check your email')
        ->assertSee($user->email)
        ->assertSee('Sign in')
        ->assertSee('Resend code')
        ->assertSee('Use a different email')
        ->assertFormFieldHidden('email');
})->with('sign-in pages');

it('sends a new code at once, and only the newest one works', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->call('resendCode')
        ->assertNotified('New code sent');

    [$firstCode, $secondCode] = issuedCodes();

    if ($firstCode === $secondCode) {
        $this->markTestSkipped('Both codes happen to be the same.');
    }

    $component
        ->fillForm(['code' => $firstCode])
        ->call('authenticate')
        ->assertHasFormErrors(['code']);

    $component
        ->fillForm(['code' => $secondCode])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

it('signs in only the address the code was sent to', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSet('codeSentTo', $user->email);

    expect(fn () => $component->set('codeSentTo', 'someone-else@example.com'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('submits the code rather than asking for another one', function (string $page, User $user): void {
    Livewire::test($page, signInPageParameters($page))
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSeeHtml('wire:submit="authenticate"');
})->with('sign-in pages');

/*
|--------------------------------------------------------------------------
| Requesting a code
|--------------------------------------------------------------------------
*/

it('issues a code and moves on to asking for it', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertHasNoFormErrors()
        ->assertSet('hasRequestedCode', true);

    expect(issuedCodes())->toHaveCount(1);
});

it('matches the address regardless of how it is capitalised', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => strtoupper($user->email)])
        ->call('requestCode');

    expect(issuedCodes())->toHaveCount(1);
});

it('turns down an address with no account behind it', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => 'nobody@example.com'])
        ->call('requestCode')
        ->assertHasFormErrors(['email'])
        ->assertSet('hasRequestedCode', false);

    expect(issuedCodes())->toBeEmpty();
});

it('turns down an address that is not an email at all', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => 'not-an-email'])
        ->call('requestCode')
        ->assertHasFormErrors(['email' => 'email'])
        ->assertSet('hasRequestedCode', false);

    expect(issuedCodes())->toBeEmpty();
});

it('issues no code to a user who cannot reach the panel', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = tenantOwner(Tenant::factory()->create(['slug' => 't1']));

    // A real account, but not one that can use this panel. It is refused in
    // exactly the same words as an address nobody owns.
    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertHasFormErrors(['email'])
        ->assertSet('hasRequestedCode', false);

    expect(issuedCodes())->toBeEmpty();
});

it('will not request a code without an address', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => ''])
        ->call('requestCode')
        ->assertHasFormErrors(['email' => 'required']);

    expect(issuedCodes())->toBeEmpty();
});

it('sends a new code without the code field being filled in', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    // The code field is visible and required on step two, but asking for a
    // replacement must not trip over it being empty.
    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->call('resendCode')
        ->assertHasNoFormErrors();

    expect(issuedCodes())->toHaveCount(2);
});

it('never makes anyone wait, however many codes they ask for', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email]);

    for ($request = 0; $request < 10; $request++) {
        $component->call('startOver')
            ->fillForm(['email' => $user->email])
            ->call('requestCode')
            ->assertHasNoFormErrors()
            ->assertSet('hasRequestedCode', true);
    }

    expect(issuedCodes())->toHaveCount(10);
});

it('goes back to the address step on request', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSet('hasRequestedCode', true)
        ->call('startOver')
        ->assertSet('hasRequestedCode', false)
        ->assertFormSet(['email' => $user->email]);
});

/*
|--------------------------------------------------------------------------
| The code step
|--------------------------------------------------------------------------
*/

it('signs in as soon as the last digit is typed or a code is pasted', function (string $page, User $user): void {
    Livewire::test($page, signInPageParameters($page))
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSeeHtml('shouldSubmitOnCompletion: true')
        ->assertSeeHtml('x-on:paste.prevent="distribute(')
        ->assertSeeHtml('focusInput(0)');
})->with('sign-in pages');

it('draws each step its own button row', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    Livewire::test(PlatformLogin::class)
        ->assertSeeHtml('.form-actions-email"')
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSeeHtml('.form-actions-code"')
        ->call('startOver')
        ->assertSeeHtml('.form-actions-email"');
});

it('says how many digits the code has', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSee(sprintf('%d-digit code', config()->integer('otp.length')));
});

it('turns down a code that is not all digits', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $component
        ->fillForm(['code' => str_repeat('a', config()->integer('otp.length'))])
        ->call('authenticate')
        ->assertHasFormErrors(['code']);

    $this->assertGuest();
});

/*
|--------------------------------------------------------------------------
| Signing in
|--------------------------------------------------------------------------
*/

it('signs an admin in with the code that was issued', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $component
        ->fillForm(['email' => $user->email, 'code' => issuedCodes()[0]])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

it('refuses the retired master code', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    // In the one-in-a-million case the real code is 020198, it should work.
    if (issuedCodes()[0] === '020198') {
        $this->markTestSkipped('The issued code happens to be 020198.');
    }

    $component
        ->fillForm(['email' => $user->email, 'code' => '020198'])
        ->call('authenticate')
        ->assertHasFormErrors(['code']);

    $this->assertGuest();
});

it('signs a tenant owner into their own tenant panel', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 't1']);
    Filament::setCurrentPanel(FilamentPanel::Tenant->value);
    $user = tenantOwner($tenant);

    $component = Livewire::test(TenantLogin::class, ['tenant' => 't1'])
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $component
        ->fillForm(['email' => $user->email, 'code' => issuedCodes()[0]])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

it('signs the product team in on a tenant subdomain they staff no part of', function (): void {
    // The users resource in the tenant panel puts a tenancy global scope on
    // User, and sign-in looks accounts up by address. The product team are on no
    // tenant's roster, so were that scope to reach the lookup they would
    // be told their own account does not exist. Booting the panel is what
    // registers the scope, so this signs in with it in place.
    $user = platformAdmin();

    Tenant::factory()->create(['slug' => 't1']);
    Filament::setCurrentPanel(FilamentPanel::Tenant->value);
    Filament::bootCurrentPanel();

    $component = Livewire::test(TenantLogin::class, ['tenant' => 't1'])
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertHasNoFormErrors();

    $component
        ->fillForm(['email' => $user->email, 'code' => issuedCodes()[0]])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

it('identifies no tenant until someone has signed in', function (): void {
    // Why the scope above cannot reach sign-in: Filament resolves the tenant
    // from the authenticated user, so a visitor at the login page has none,
    // and the scope leaves every query alone while that is true.
    Tenant::factory()->create(['slug' => 't1']);

    $this->get('http://t1.hospitality.test/dashboard/login')->assertOk();

    expect(Filament::getTenant())->toBeNull();
});

it('still refuses a code to an address with no account at all', function (): void {
    Tenant::factory()->create(['slug' => 't1']);
    Filament::setCurrentPanel(FilamentPanel::Tenant->value);
    Filament::bootCurrentPanel();

    Livewire::test(TenantLogin::class, ['tenant' => 't1'])
        ->fillForm(['email' => 'nobody@example.com'])
        ->call('requestCode')
        ->assertHasFormErrors(['email']);
});

it('sends no code on a tenant subdomain to an account of another tenant', function (): void {
    Tenant::factory()->create(['slug' => 't1']);
    $elsewhere = tenantOwner(Tenant::factory()->create(['slug' => 't2']));
    Filament::setCurrentPanel(FilamentPanel::Tenant->value);

    // One email belongs to one tenant only: t2's owner has no account at t1.
    Livewire::test(TenantLogin::class, ['tenant' => 't1'])
        ->fillForm(['email' => $elsewhere->email])
        ->call('requestCode')
        ->assertHasFormErrors(['email'])
        ->assertSet('hasRequestedCode', false);

    expect(issuedCodes())->toBeEmpty();
});

it('sends no code to a blocked account, and says it is blocked', function (string $page, User $user): void {
    $user->forceFill(['is_active' => false])->save();

    Livewire::test($page, signInPageParameters($page))
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertHasFormErrors(['email'])
        ->assertSee('This account is blocked.');

    expect(issuedCodes())->toBeEmpty();
})->with('sign-in pages');

it('shuts a blocked account out of a panel it was already signed into', function (): void {
    $user = platformAdmin();

    $this->actingAs($user)->get('http://hospitality.test/dashboard')->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->actingAs($user->refresh())->get('http://hospitality.test/dashboard')->assertForbidden();
});

it('marks the address verified once a code has been used', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();
    $user->forceFill(['email_verified_at' => null])->save();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $component
        ->fillForm(['email' => $user->email, 'code' => issuedCodes()[0]])
        ->call('authenticate');

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
});

it('turns the first submit into a code request', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('authenticate')
        ->assertSet('hasRequestedCode', true);

    expect(issuedCodes())->toHaveCount(1);
    $this->assertGuest();
});

/*
|--------------------------------------------------------------------------
| Rejecting a code
|--------------------------------------------------------------------------
*/

it('rejects a code that is not the one issued', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $wrongCode = str_pad((string) ((int) issuedCodes()[0] + 1), 6, '0', STR_PAD_LEFT);

    $component
        ->fillForm(['email' => $user->email, 'code' => $wrongCode])
        ->call('authenticate')
        ->assertHasFormErrors(['code']);

    $this->assertGuest();
});

it('rejects a code that has expired', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $code = issuedCodes()[0];

    $this->travel(config()->integer('otp.ttl') + 1)->minutes();

    $component
        ->fillForm(['email' => $user->email, 'code' => $code])
        ->call('authenticate')
        ->assertHasFormErrors(['code']);

    $this->assertGuest();
});

it('re-checks panel access when the code is submitted', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $code = issuedCodes()[0];

    // Access is taken away between asking for the code and using it.
    $user->forceFill(['is_admin' => false])->save();

    $component
        ->fillForm(['email' => $user->email, 'code' => $code])
        ->call('authenticate')
        ->assertHasFormErrors(['code']);

    $this->assertGuest();
});

it('will not let a code be used twice', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $code = issuedCodes()[0];

    $component->fillForm(['email' => $user->email, 'code' => $code])->call('authenticate');
    $this->assertAuthenticatedAs($user);

    auth()->logout();

    // Replaying the very same submission on the very same page.
    $component->call('authenticate')->assertHasFormErrors(['code']);

    $this->assertGuest();
});

it('will not accept a code against a swapped-in address', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();
    $other = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    // Someone editing the request to name another address. The address
    // signed in with is the locked one the code went to, never the form's.
    $component
        ->fillForm(['email' => $other->email, 'code' => issuedCodes()[0]])
        ->call('authenticate');

    $this->assertAuthenticatedAs($user);
});

it('clears the boxes after a wrong code so the next try starts clean', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $wrongCode = str_pad((string) (((int) issuedCodes()[0] + 1) % 1000000), 6, '0', STR_PAD_LEFT);

    $component
        ->fillForm(['code' => $wrongCode])
        ->call('authenticate')
        ->assertHasFormErrors(['code'])
        ->assertSet('data.code', null);
});

it('replaces a code burnt by wrong guesses straight away', function (): void {
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    $component = Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode');

    $user->oneTimePasswords()->update(['attempts' => config()->integer('otp.max_attempts')]);

    $component->call('resendCode')
        ->fillForm(['code' => issuedCodes()[1]])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

it('says so when the email service refuses the code', function (): void {
    Exceptions::fake();
    Mail::extend('refusing', fn (): AbstractTransport => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('525 5.7.1 Unauthorized IP address');
        }

        public function __toString(): string
        {
            return 'refusing';
        }
    });
    config()->set('mail.mailers.refusing', ['transport' => 'refusing']);
    config()->set('mail.default', 'refusing');

    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    $user = platformAdmin();

    Livewire::test(PlatformLogin::class)
        ->fillForm(['email' => $user->email])
        ->call('requestCode')
        ->assertSet('hasRequestedCode', false)
        ->assertHasFormErrors(['email']);

    Exceptions::assertReported(TransportException::class);

    // The code nobody received is retired.
    expect($user->oneTimePasswords()->live()->exists())->toBeFalse();
});
