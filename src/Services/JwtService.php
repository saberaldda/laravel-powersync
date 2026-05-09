<?php

namespace Saberaldda\LaravelPowerSync\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\File;
use Saberaldda\LaravelPowerSync\Exceptions\PowerSyncException;

class JwtService
{
    /**
     * Generate a signed RS256 JWT for the given user.
     *
     * @param  \Illuminate\Contracts\Auth\Authenticatable  $user
     * @param  array  $extraClaims  Additional payload claims (e.g. organization_id)
     */
    public function generateToken($user, array $extraClaims = []): string
    {
        $privateKey = $this->readKey('private_key');
        $kid        = config('powersync.kid', 'default');
        $ttl        = (int) config('powersync.token_ttl', 3600);

        $payload = array_merge([
            'sub' => (string) $user->getAuthIdentifier(),
            'iat' => now()->timestamp,
            'exp' => now()->addSeconds($ttl)->timestamp,
            'aud' => config('powersync.url'),
            'iss' => config('app.url'),
        ], $extraClaims);

        try {
            return JWT::encode($payload, $privateKey, 'RS256', $kid);
        } catch (\Throwable $e) {
            throw new PowerSyncException('JWT signing failed: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Build the JWKS response body that PowerSync polls to verify client tokens.
     */
    public function getJwks(): array
    {
        $publicKeyPem = $this->readKey('public_key');
        $resource     = openssl_pkey_get_public($publicKeyPem);

        if ($resource === false) {
            throw new PowerSyncException('Failed to parse PowerSync public key — ensure it is a valid PEM RSA key.');
        }

        $details = openssl_pkey_get_details($resource);

        return [
            'keys' => [
                [
                    'kty' => 'RSA',
                    'alg' => 'RS256',
                    'use' => 'sig',
                    'kid' => config('powersync.kid', 'default'),
                    'n'   => $this->base64UrlEncode($details['rsa']['n']),
                    'e'   => $this->base64UrlEncode($details['rsa']['e']),
                ],
            ],
        ];
    }

    private function readKey(string $configKey): string
    {
        $relativePath = config("powersync.{$configKey}");

        if (empty($relativePath)) {
            throw new PowerSyncException("PowerSync config 'powersync.{$configKey}' is not set.");
        }

        $fullPath = storage_path($relativePath);

        if (! File::exists($fullPath)) {
            throw new PowerSyncException(
                "PowerSync key file not found: {$fullPath}. Run: php artisan powersync:generate-keys"
            );
        }

        return File::get($fullPath);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(str_replace(['+', '/'], ['-', '_'], base64_encode($data)), '=');
    }
}
