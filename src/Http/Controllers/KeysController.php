<?php

namespace Saberaldda\LaravelPowerSync\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Saberaldda\LaravelPowerSync\Exceptions\PowerSyncException;
use Saberaldda\LaravelPowerSync\Services\JwtService;

class KeysController extends Controller
{
    public function __construct(protected JwtService $jwt) {}

    public function keys(): JsonResponse
    {
        try {
            return response()->json($this->jwt->getJwks());
        } catch (PowerSyncException $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
