<?php

namespace Saberaldda\LaravelPowerSync;

use Closure;
use Illuminate\Http\Request;

class PowerSyncManager
{
    protected ?Closure $tokenClaimsCallback = null;
    protected ?Closure $uploadAuthorizerCallback = null;
    protected array $tableHooks = [];

    /**
     * Register extra JWT claims for the PowerSync token.
     *
     * Use for multi-tenant apps to inject tenant_id, role, or any custom claim
     * that your Sync Rules/Streams read via request.jwt().
     *
     * Callback signature: fn($user, Request $request): array
     */
    public function buildTokenWith(Closure $callback): static
    {
        $this->tokenClaimsCallback = $callback;

        return $this;
    }

    /**
     * Register an upload authorizer callback.
     *
     * Called before every upload batch. Return the tenant identifier string
     * for multi-tenant apps, or null for single-tenant apps.
     * Throw any exception to deny the request.
     *
     * Callback signature: fn($user, Request $request): ?string
     */
    public function authorizeUploadWith(Closure $callback): static
    {
        $this->uploadAuthorizerCallback = $callback;

        return $this;
    }

    /**
     * Register a per-table hook that runs before every upsert on that table.
     *
     * Use for data normalization, back-compat transforms, or derived field
     * computation (e.g. calculating daily_amount from total/days).
     *
     * Callback signature: fn(array $data, string $id, string $op): array
     */
    public function beforeUpsert(string $table, Closure $callback): static
    {
        $this->tableHooks[$table] = $callback;

        return $this;
    }

    public function getExtraTokenClaims($user, Request $request): array
    {
        if ($this->tokenClaimsCallback) {
            return ($this->tokenClaimsCallback)($user, $request);
        }

        return [];
    }

    /**
     * Run the upload authorizer and return the tenant ID (or null).
     *
     * @throws \Exception when authorization fails
     */
    public function authorizeUpload($user, Request $request): ?string
    {
        if ($this->uploadAuthorizerCallback) {
            return ($this->uploadAuthorizerCallback)($user, $request);
        }

        return null;
    }

    public function runTableHook(string $table, array $data, string $id, string $op): array
    {
        if (isset($this->tableHooks[$table])) {
            return ($this->tableHooks[$table])($data, $id, $op);
        }

        return $data;
    }

    public function hasTableHook(string $table): bool
    {
        return isset($this->tableHooks[$table]);
    }
}
