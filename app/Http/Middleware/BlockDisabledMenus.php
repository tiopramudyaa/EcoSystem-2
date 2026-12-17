<?php

namespace App\Http\Middleware;

use App\Services\MenuVisibilityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menutup URL/API milik menu berstatus 'disabled' (Menu Management).
 *
 * Slug diambil dari middleware rute: `menu:a,b` (OR), `menu.can:slug,aksi`, `menu.owner:slug`, `menu.approver:modul,slug1,slug2`.
 * Rute diblok bila SATU middleware gerbangnya hanya berisi slug yang semuanya disabled. Tidak butuh login (halaman
 * Tamu (tanpa sesi karyawan) tidak pernah diblok di sini; middleware auth rute yang menjawab mereka.
 * Rute tanpa middleware menu (mis. /dashboard, /profile, /login) tidak pernah diblok dan tidak membaca cache atau database.
 * Rute bermiddleware menu membaca cache satu kali (satu entri berisi semua daftar), dan database hanya bila cache kosong.
 */
class BlockDisabledMenus
{
    private const MESSAGE = 'Halaman ini dinonaktifkan.';

    /** alias => indeks argumen mulai dari mana slug berada */
    private const ALIASES = [
        'menu'          => [\App\Http\Middleware\CheckMenuAccess::class, 0, null],
        'menu.can'      => [\App\Http\Middleware\CheckMenuPermission::class, 0, 1],
        'menu.owner'    => [\App\Http\Middleware\CheckMenuOrProjectOwner::class, 0, 1],
        'menu.approver' => [\App\Http\Middleware\CheckMenuOrDesignatedApprover::class, 1, null],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        if (!$route) {
            return $next($request);
        }

        // Murni di memori: rute tanpa middleware menu keluar di sini tanpa menyentuh cache maupun database.
        $gates = $this->gates($route->gatherMiddleware());
        if (!$gates) {
            return $next($request);
        }

        // Tamu dibiarkan lewat: middleware auth rute yang menjawab (login / 401), jadi status menu tidak bocor ke tamu.
        if ((session('user.type') ?? null) !== 'employee') {
            return $next($request);
        }

        // Satu pembacaan cache per request (daftar disabled sudah memuat turunan grup).
        $disabled = app(MenuVisibilityService::class)->disabledSlugs();
        if ($disabled && $this->blocked($gates, $disabled)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['success' => false, 'message' => self::MESSAGE], 403);
            }
            if ($request->routeIs('dashboard')) {
                abort(403, self::MESSAGE);
            }

            return redirect()->route('dashboard')->with('warning', self::MESSAGE);
        }

        return $next($request);
    }

    /** Daftar slug per middleware gerbang menu pada rute. @param array<int,mixed> $middleware @return array<int,string[]> */
    private function gates(array $middleware): array
    {
        $gates = [];
        foreach ($middleware as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $slugs = $this->slugsOf($entry);
            if ($slugs) {
                $gates[] = $slugs;
            }
        }

        return $gates;
    }

    /** @param array<int,string[]> $gates @param string[] $disabled */
    private function blocked(array $gates, array $disabled): bool
    {
        foreach ($gates as $slugs) {
            if (!array_diff($slugs, $disabled)) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] */
    private function slugsOf(string $entry): array
    {
        [$name, $args] = array_pad(explode(':', $entry, 2), 2, '');
        foreach (self::ALIASES as $alias => [$class, $from, $count]) {
            if ($name === $alias || $name === $class) {
                $list = $args === '' ? [] : explode(',', $args);
                $list = array_slice($list, $from, $count);

                return array_values(array_filter(array_map('trim', $list), fn ($s) => $s !== ''));
            }
        }

        return [];
    }
}
