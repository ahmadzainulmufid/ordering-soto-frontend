<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

function staffToken(int $exp): string
{
    return 'h.' . rtrim(strtr(base64_encode(json_encode(['exp' => $exp])), '+/', '-_'), '=') . '.s';
}

function staffSession(string $role, ?int $exp = null): array
{
    return ['auth_token' => staffToken($exp ?? time() + 3600), 'user' => ['role' => $role]];
}

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['*/auth/profile' => Http::response(['data' => ['role' => 'kitchen']]), '*' => Http::response(['data' => []])]);
});

test('setiap rute staf memakai pengecekan peran', function () {
    $staff = collect(Route::getRoutes())->filter(
        fn ($route) => preg_match('#^(owner|admin|cashier|kitchen)/#', $route->uri())
    );

    expect($staff)->not->toBeEmpty();

    foreach ($staff as $route) {
        expect(collect($route->gatherMiddleware())->contains(fn ($m) => str_starts_with($m, 'staff:')))
            ->toBeTrue($route->uri());
    }
});

test('pengunjung tanpa login diarahkan ke halaman login', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/owner/dashboard', '/owner/setting', '/admin/menu', '/admin/orders', '/cashier/orders', '/kitchen/orders']);

test('aksi tanpa login ditolak dan tidak diteruskan ke API', function () {
    $this->patch('/cashier/orders/1/pay')->assertRedirect(route('login'));
    $this->delete('/owner/users/1')->assertRedirect(route('login'));
    Http::assertNothingSent();
});

test('peran hanya bisa membuka halamannya', function (string $role, string $url, ?string $redirect) {
    $response = $this->withSession(staffSession($role))->get($url);

    $redirect ? $response->assertRedirect(route($redirect)) : $response->assertOk();
})->with([
    ['kitchen', '/kitchen/orders', null],
    ['kitchen', '/cashier/orders', 'kitchen.orders.index'],
    ['kitchen', '/admin/menu', 'kitchen.orders.index'],
    ['cashier', '/cashier/orders', null],
    ['cashier', '/owner/dashboard', 'cashier.orders.index'],
    ['admin', '/admin/orders', null],
    ['admin', '/owner/setting', 'admin.orders.index'],
    ['owner', '/owner/dashboard', null],
    ['owner', '/admin/menu', null],
    ['owner', '/cashier/orders', null],
    ['owner', '/kitchen/orders', null],
]);

test('token kedaluwarsa dan peran tak dikenal harus login ulang', function () {
    $this->withSession(staffSession('owner', time() - 1))->get('/owner/dashboard')->assertRedirect(route('login'));
    $this->withSession(staffSession('tamu'))->get('/admin/orders')->assertRedirect(route('login'));
});

test('cookie ingat saya memulihkan sesi sesuai peran dari API', function () {
    $this->withCookie('remember_auth_token', staffToken(time() + 3600))->get('/kitchen/orders')->assertOk();
    $this->withCookie('remember_auth_token', staffToken(time() + 3600))->get('/owner/dashboard')
        ->assertRedirect(route('kitchen.orders.index'));
});
