<?php

use App\Models\Tenant;
use Illuminate\Support\Facades\Route;

it('shows a failed panel request as a notification rather than the raw error page', function (string $url): void {
    Tenant::factory()->create(['slug' => 't1']);

    $this->get($url)
        ->assertOk()
        ->assertSee('window.Livewire.interceptRequest', escape: false)
        ->assertSee('Something went wrong');
})->with([
    'product team' => 'http://hospitality.test/dashboard/login',
    'tenant' => 'http://t1.hospitality.test/dashboard/login',
]);

it('renders a server error as a friendly page', function (): void {
    config()->set('app.debug', false);
    Route::get('/__server-error', fn (): never => throw new RuntimeException('Broken on purpose.'));

    $this->get('http://hospitality.test/__server-error')
        ->assertInternalServerError()
        ->assertSee('Something went wrong on our side.')
        ->assertSee('Try again')
        ->assertDontSee('Broken on purpose.');
});

it('renders a missing page as a friendly page without offering a retry', function (): void {
    $this->get('http://hospitality.test/__nothing-lives-here')
        ->assertNotFound()
        ->assertSee('The page you were looking for is not here.')
        ->assertSee('Go to the home page')
        ->assertDontSee('Try again');
});
