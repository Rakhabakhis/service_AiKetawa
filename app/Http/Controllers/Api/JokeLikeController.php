<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\StaticJoke;
use App\Services\Content\JokeLikeService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JokeLikeController extends Controller
{
    public function __construct(
        private readonly JokeLikeService $likeService,
        private readonly TokenSessionService $tokenSessionService,
    ) {}

    public function store(int $id, Request $request): JsonResponse
    {
        $joke = StaticJoke::query()->published()->find($id);
        if (! $joke) {
            return response()->json([
                'message' => 'Jokes tidak ditemukan.',
            ], 404);
        }

        if ($joke->access_level === AccessLevel::TokenActive && $this->tokenSessionService->resolveNonExpiredToken($request) === null) {
            return response()->json([
                'message' => 'Konten ini khusus pemilik token aktif.',
                'code' => 'token_required',
            ], 401);
        }

        $result = $this->likeService->like($joke, (string) $request->ip());

        return response()->json($result);
    }
}
