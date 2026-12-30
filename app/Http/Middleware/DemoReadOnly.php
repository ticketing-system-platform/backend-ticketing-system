<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun demo boleh membuka semua data, tetapi tidak boleh mengubahnya.
 */
class DemoReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $request->user()?->isDemo()) {
            return response()->json([
                'message' => 'Mode demo: perubahan tidak disimpan.',
            ], 403);
        }

        return $next($request);
    }
}
