<?php

namespace App\Http\Middleware;

use App\Services\Token\TokenSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveToken
{
    public function __construct(
        private readonly TokenSessionService $tokenSessionService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tokenSessionService->resolveNonExpiredToken($request) !== null) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => 'Token aktif diperlukan untuk mengakses fitur ini.',
                'code' => 'token_required',
            ], 401);
        }

        return redirect()->route('token.gate');
    }
}
