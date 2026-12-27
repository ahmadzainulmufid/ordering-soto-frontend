<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffRole
{
    /** Halaman utama untuk setiap peran staf. */
    public const HOME_ROUTES = [
        'owner'   => 'owner.dashboard',
        'admin'   => 'admin.orders.index',
        'cashier' => 'cashier.orders.index',
        'kitchen' => 'kitchen.orders.index',
    ];

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $this->restoreRememberedSession($request);

        $role = strtolower($request->session()->get('user.role') ?? '');

        if (! isset(self::HOME_ROUTES[$role]) || $this->isExpired($request->session()->get('auth_token'))) {
            $request->session()->forget(['auth_token', 'user']);
            cookie()->queue(cookie()->forget('remember_auth_token'));

            return redirect()->route('login')->with('error', 'Silakan login terlebih dahulu.');
        }

        if (! in_array($role, $roles, true)) {
            return redirect()->route(self::HOME_ROUTES[$role])
                ->with('error', 'Anda tidak memiliki akses ke halaman tersebut.');
        }

        return $next($request);
    }

    /** Pulihkan sesi dari cookie "ingat saya" dengan memeriksa token ke API. */
    private function restoreRememberedSession(Request $request): void
    {
        $token = $request->cookie('remember_auth_token');

        if ($request->session()->has('auth_token') || ! is_string($token) || $this->isExpired($token)) {
            return;
        }

        $response = rescue(fn () => Http::withToken($token)
            ->timeout(10)
            ->get(config('services.api.base_url') . '/auth/profile'));

        if ($response?->successful()) {
            $request->session()->put(['auth_token' => $token, 'user' => $response->json('data')]);
        }
    }

    /** Hanya membaca masa berlaku. Tanda tangan token tetap diperiksa oleh API. */
    private function isExpired(?string $token): bool
    {
        $payload = json_decode(
            base64_decode(strtr(explode('.', Str::after($token ?? '', 'Bearer '))[1] ?? '', '-_', '+/')),
            true
        );

        return ($payload['exp'] ?? 0) <= time();
    }
}
