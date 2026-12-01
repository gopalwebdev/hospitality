<?php

use App\Enums\FilamentPanel;
use App\Enums\Locale;
use App\Enums\Role;
use App\Models\MenuItem;
use App\Models\Role as RoleModel;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the full application and run against a migrated,
| transaction-wrapped database. Unit tests stay free of the framework so
| they remain fast and isolated.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->afterEach(function (): void {
    // This process's own directory only: under --parallel the other workers
    // are mid-test, and their logs are still being read.
    File::deleteDirectory(testLogDirectory());
})->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Redirect the one-time password log channel into a file this test owns.
 *
 * Sign-in codes are delivered by being written to a log, so reading them back
 * out of one is how a test walks through the real sign-in flow.
 *
 * @return Closure(): list<string> a reader returning every code logged so far
 */
function captureIssuedCodes(): Closure
{
    $path = testLogDirectory().'/otp-'.Str::random(8).'.log';

    // Codes reach people by email; the log copy is opt-in and off by default.
    config()->set('otp.log_codes', true);

    config()->set('logging.channels.otp', [
        'driver' => 'single',
        'path' => $path,
    ]);

    Log::forgetChannel('otp');

    return issuedCodes(...);
}

/**
 * Where this test process writes the logs a test reads back.
 *
 * One directory per parallel worker (`ParallelTesting::token()`), so a worker
 * clearing its own after a test never deletes a log another worker is still
 * reading. A serial run has no token and uses `serial`.
 */
function testLogDirectory(): string
{
    $token = ParallelTesting::token();

    return storage_path('logs/testing/'.($token === false ? 'serial' : 'worker-'.$token));
}

/**
 * Every sign-in code logged since captureIssuedCodes() redirected the channel.
 *
 * Read from the path this test's config holds, so it needs no state of its
 * own carried between the test and its beforeEach().
 *
 * @return list<string>
 */
function issuedCodes(): array
{
    $path = config()->string('logging.channels.otp.path');

    if (! file_exists($path)) {
        return [];
    }

    preg_match_all('/"code":"(\d+)"/', (string) file_get_contents($path), $matches);

    return $matches[1];
}

/**
 * Authenticate as a user for the rest of the test, as `$this->actingAs()` does.
 *
 * The helpers below run outside the test closure, where `test()` hands back
 * Pest's proxy rather than the test case; this does what InteractsWithAuthentication::be()
 * does, typed, so it can be called from anywhere in the suite.
 */
function signInAs(User $user): void
{
    $user->wasRecentlyCreated = false;

    auth()->guard()->setUser($user);
    auth()->shouldUse(config()->string('auth.defaults.guard'));
}

/**
 * A tenant's settings row, which every tenant is created with.
 *
 * The relation is a HasOne and so typed nullable; a test that reaches for the
 * settings of a tenant without them is broken, and says so here.
 */
function settingsOf(Tenant $tenant): TenantSetting
{
    return $tenant->settings ?? throw new LogicException(sprintf('Tenant %d has no settings row.', $tenant->id));
}

/**
 * Sign in as a user of the given tenant and put the panel in that
 * tenant's context, the way a request to its subdomain would.
 */
function enterTenantPanel(Tenant $tenant, Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    $user->tenants()->attach($tenant);

    signInAs($user);
    Filament::setCurrentPanel(FilamentPanel::Tenant->value);

    // Booting is what registers the tenancy global scopes, which a request
    // gets from Filament's middleware. Without it a Livewire test would see
    // every tenant's records and prove nothing about tenant isolation.
    Filament::bootCurrentPanel();
    Filament::setTenant($tenant);

    return $user;
}

/**
 * Charge a tenant's GST at a total rate, split into the halves it is levied in.
 *
 * Settings keep CGST and SGST rather than one rate, because that is how the
 * tax is levied and how an invoice has to show it. Almost every test cares
 * only about what the two come to, so the split is done once here.
 */
function taxTenantAt(Tenant $tenant, int $totalRate, bool $pricesIncludeTax = false): void
{
    $half = intdiv($totalRate, 2);

    settingsOf($tenant)->update([
        'cgst_rate' => $half,
        'sgst_rate' => $totalRate - $half,
        'prices_include_tax' => $pricesIncludeTax,
    ]);
}

/**
 * The diet marks an item carries, as the multi-select posts them.
 *
 * An item may carry more than one — vegetarian and vegan together — so a form
 * filled with an existing item has to send them all back or the save drops one.
 *
 * @return list<string>
 */
function dietValues(MenuItem $item): array
{
    $values = [];

    foreach ($item->diets ?? [] as $diet) {
        $values[] = $diet->value;
    }

    return $values;
}

/**
 * Sign in as a member of the product team, with their panel current.
 */
function enterProductTeamPanel(): User
{
    $user = User::factory()->admin()->create();

    signInAs($user);
    Filament::setCurrentPanel(FilamentPanel::Platform->value);
    Filament::bootCurrentPanel();

    return $user;
}

/**
 * The component a Livewire test is driving, as the class it was mounted as.
 *
 * `Livewire::test()` is not generic over the class it is handed, so its
 * instance() is a plain Component; this checks it and hands it back typed.
 *
 * @template TComponent of Component
 *
 * @param  Testable<Component>  $testable
 * @param  class-string<TComponent>  $class
 * @return TComponent
 */
function componentOf(Testable $testable, string $class): Component
{
    $component = $testable->instance();

    return $component instanceof $class
        ? $component
        : throw new LogicException(sprintf('Expected a %s, the test is driving a %s.', $class, $component::class));
}

/**
 * The Filament table a Livewire test's component renders.
 *
 * @param  Testable<Component>  $testable
 */
function tableOf(Testable $testable): Table
{
    $component = $testable->instance();

    return $component instanceof HasTable
        ? $component->getTable()
        : throw new LogicException(sprintf('%s has no table.', $component::class));
}

/**
 * The HTML of the modal a just-mounted action opened.
 *
 * A Filament modal comes back as a partial of its own and the component's
 * html() holds none of it (`.ai/rules/filament.md`).
 *
 * @param  Testable<Component>  $testable
 */
function actionModalHtml(Testable $testable): string
{
    // Testable serves `effects` through __get() and has no __isset(), so
    // neither a typed property read nor data_get() reaches it.
    $effects = $testable->__get('effects');
    $partials = is_array($effects) ? ($effects['partials'] ?? null) : null;

    foreach (is_array($partials) ? $partials : [] as $key => $html) {
        if (is_string($key) && str_starts_with($key, 'action-modals') && is_string($html)) {
            return $html;
        }
    }

    return '';
}

/**
 * A panel this application registers, which is never missing.
 */
function panelOf(FilamentPanel $panel): Panel
{
    return Filament::getPanel($panel->value) ?? throw new LogicException(sprintf('No %s panel is registered.', $panel->value));
}

/**
 * One of the built-in roles, as this application's Role model.
 *
 * Spatie's findByName() is typed to its own Role contract, which knows nothing
 * of isBuiltIn() or of being a Model a resource can authorise.
 */
function roleNamed(Role|string $role): RoleModel
{
    return RoleModel::query()->where('name', $role instanceof Role ? $role->value : $role)->sole();
}

/**
 * One language of a translated attribute, as the string the page should show.
 *
 * spatie/laravel-translatable types getTranslation() as mixed.
 */
function translationOf(Model $model, string $attribute, Locale $locale = Locale::English): string
{
    $translations = method_exists($model, 'getTranslations') ? $model->getTranslations($attribute) : [];
    $value = is_array($translations) ? ($translations[$locale->value] ?? null) : null;

    return is_string($value) ? $value : throw new LogicException(sprintf('%s has no %s %s.', $model::class, $locale->value, $attribute));
}

/**
 * The pending command `$this->artisan()` returns while console output is mocked.
 *
 * Typed as PendingCommand|int because it returns the exit code when mocking
 * is off; it is never off in this suite.
 */
function pendingArtisan(TestCase $test, string $command): PendingCommand
{
    $pending = $test->artisan($command);

    return $pending instanceof PendingCommand ? $pending : throw new LogicException('Console output is not being mocked.');
}

/**
 * Every row a Filament table holds, whichever kind of collection it came in.
 *
 * @param  Testable<Component>  $testable
 * @return array<mixed>
 */
function tableRecords(Testable $testable): array
{
    $records = tableOf($testable)->getRecords();

    return $records instanceof Enumerable ? $records->all() : $records->items();
}

/**
 * A whole number out of a JSON response, which is typed mixed.
 *
 * @param  TestResponse<Response>  $response
 */
function jsonInteger(TestResponse $response, string $key): int
{
    $value = $response->json($key);

    return is_int($value) ? $value : throw new LogicException(sprintf('The response has no integer %s.', $key));
}
