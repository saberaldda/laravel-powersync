<?php

namespace Saberaldda\LaravelPowerSync\Facades;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Saberaldda\LaravelPowerSync\PowerSyncManager;

/**
 * @method static PowerSyncManager buildTokenWith(Closure $callback)
 * @method static PowerSyncManager authorizeUploadWith(Closure $callback)
 * @method static PowerSyncManager beforeUpsert(string $table, Closure $callback)
 * @method static array           getExtraTokenClaims($user, Request $request)
 * @method static string|null     authorizeUpload($user, Request $request)
 * @method static array           runTableHook(string $table, array $data, string $id, string $op)
 * @method static bool            hasTableHook(string $table)
 *
 * @see \Saberaldda\LaravelPowerSync\PowerSyncManager
 */
class PowerSync extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PowerSyncManager::class;
    }
}
