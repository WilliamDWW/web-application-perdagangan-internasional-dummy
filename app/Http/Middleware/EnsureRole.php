<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login');
        }

        if (! $user->hasRole(...$roles)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Forbidden. Role Anda (' . $user->role . ') tidak memiliki hak akses untuk aksi ini.',
                ], 403);
            }

            abort(403, 'Akses ditolak. Role Anda tidak memiliki kewenangan untuk halaman/aksi ini.');
        }

        return $next($request);
    }
}
