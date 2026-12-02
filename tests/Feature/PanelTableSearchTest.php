<?php

use App\Models\Tenant;

it('draws every table search box wider than Filament does, in both panels', function (string $url): void {
    Tenant::factory()->create(['slug' => 't1']);

    // On the sign-in page, so on every page after it.
    $this->get($url)
        ->assertOk()
        ->assertSee('.fi-ta-search-field {', escape: false)
        ->assertSee('width: 24rem;', escape: false);
})->with([
    'product team' => 'http://hospitality.test/dashboard/login',
    'tenant' => 'http://t1.hospitality.test/dashboard/login',
]);
