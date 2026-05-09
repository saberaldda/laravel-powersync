<?php

namespace Saberaldda\LaravelPowerSync\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Saberaldda\LaravelPowerSync\Exceptions\PowerSyncException;
use Saberaldda\LaravelPowerSync\Facades\PowerSync;
use Saberaldda\LaravelPowerSync\Services\JwtService;

class TokenController extends Controller
{
    public function __construct(protected JwtService $jwt) {}

    public function token(Request $request): JsonResponse
    {
        $user = $request->user();

        try {
            $extraClaims = PowerSync::getExtraTokenClaims($user, $request);
            $token       = $this->jwt->generateToken($user, $extraClaims);
        } catch (PowerSyncException $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }

        $ttl = (int) config('powersync.token_ttl', 3600);

        return response()->json([
            'token'      => $token,
            'expires_at' => now()->addSeconds($ttl)->toISOString(),
        ]);
    }
}
