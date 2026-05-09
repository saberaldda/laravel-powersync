<?php

return [

    /*
    |--------------------------------------------------------------------------
    | RSA Key Paths
    |--------------------------------------------------------------------------
    |
    | Paths to the RSA PEM key files relative to storage_path().
    | Generate them with:  php artisan powersync:generate-keys
    |
    */

    'private_key' => env('POWERSYNC_PRIVATE_KEY', 'powersync/private.key'),
    'public_key'  => env('POWERSYNC_PUBLIC_KEY',  'powersync/public.key'),

    /*
    |--------------------------------------------------------------------------
    | Key ID  (kid)
    |--------------------------------------------------------------------------
    |
    | Must match across the JWT header and the JWKS response.
    | powersync:generate-keys prints a stable kid derived from your public key.
    |
    */

    'kid' => env('POWERSYNC_KID', 'default'),

    /*
    |--------------------------------------------------------------------------
    | PowerSync Instance URL
    |--------------------------------------------------------------------------
    |
    | Used as the JWT `aud` (audience) claim.
    | Cloud:       https://<id>.powersync.journeyapps.com
    | Self-hosted: your own instance URL
    |
    */

    'url' => env('POWERSYNC_URL'),

    /*
    |--------------------------------------------------------------------------
    | Token TTL  (seconds)
    |--------------------------------------------------------------------------
    |
    | How long each JWT is valid. PowerSync rejects tokens older than 3600 s
    | by default; the hard maximum is 86400 (24 h).
    | Recommended: 3600 (1 h).
    |
    */

    'token_ttl' => env('POWERSYNC_TOKEN_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | route_prefix      — URL prefix for all PowerSync endpoints.
    | route_middleware  — Middleware applied to /token and /upload (auth required).
    | keys_middleware   — Middleware for GET /keys (must stay public so the
    |                     PowerSync service can fetch it without credentials).
    | register_routes   — Set false to skip auto-registration and manage routes
    |                     yourself (publish with --tag=powersync-routes).
    |
    */

    'route_prefix'     => env('POWERSYNC_ROUTE_PREFIX', 'api/powersync'),
    'route_middleware' => ['api', 'auth:sanctum'],
    'keys_middleware'  => ['api'],
    'register_routes'  => true,

    /*
    |--------------------------------------------------------------------------
    | Tenant Column  (multi-tenant only)
    |--------------------------------------------------------------------------
    |
    | The database column that scopes rows to a tenant (e.g. organization_id).
    | When set, the upload processor:
    |   - Forces this column on every write (prevents ownership hijack).
    |   - Blocks writes/deletes that target another tenant's rows.
    |
    | Leave null for single-tenant applications — tenant checks are skipped.
    |
    | For multi-tenant apps also register an authorizer:
    |
    |   PowerSync::authorizeUploadWith(function ($user, $request) {
    |       $tenantId = $request->input('organization_id');
    |       abort_if(! $user->organizations->contains($tenantId), 403);
    |       return $tenantId;
    |   });
    |
    */

    'tenant_column' => env('POWERSYNC_TENANT_COLUMN', null),

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | Maps table names to Eloquent models. Only listed tables are accepted
    | on the upload endpoint — anything else is silently skipped.
    |
    | Per-table options:
    |
    |   model         (required) Eloquent model class.
    |
    |   sync_by       (optional) How this table is scoped in sync_streams.yaml.
    |                 Used by `php artisan powersync:sync-streams` to generate
    |                 the correct bucket definition for each table.
    |
    |                 'tenant' — rows scoped to a tenant (uses tenant_column).
    |                 'user'   — rows scoped to the authenticated user (sub claim).
    |                 'global' — no filter; all rows sync to every user.
    |
    |                 Tables without sync_by are written to the DB normally but
    |                 are omitted from the generated YAML with a warning.
    |
    |   sync_column   (optional) Override the column used in the WHERE clause
    |                 for this table's sync bucket. Defaults to tenant_column
    |                 (for sync_by=tenant) or 'user_id' (for sync_by=user).
    |
    |   conflict_keys (optional) Composite unique columns. When an INSERT
    |                 matches an existing row on all of these columns, it is
    |                 converted to an UPDATE on that row instead of failing.
    |                 Useful for junction tables and upsert-style writes.
    |
    |   overrides     (optional) Fields forced on every write regardless of
    |                 what the client sends. Good for server-controlled status
    |                 fields (e.g. force status = 'pending' on new records).
    |
    | Example:
    |
    |   'todos' => [
    |       'model'         => \App\Models\Todo::class,
    |       'sync_by'       => 'tenant',
    |       'conflict_keys' => ['user_id', 'list_id'],
    |       'overrides'     => ['status' => 'pending'],
    |   ],
    |
    |   'categories' => [
    |       'model'   => \App\Models\Category::class,
    |       'sync_by' => 'global',
    |   ],
    |
    |   'notes' => [
    |       'model'       => \App\Models\Note::class,
    |       'sync_by'     => 'user',
    |       'sync_column' => 'created_by',
    |   ],
    |
    */

    'tables' => [
        //
    ],

    /*
    |--------------------------------------------------------------------------
    | Nullable Foreign Keys
    |--------------------------------------------------------------------------
    |
    | When an FK value points at a record that does not yet exist server-side
    | (sync ordering issue), it is set to null rather than throwing a constraint
    | violation. The client will re-upload once the referenced row arrives.
    |
    | Format: 'column_name' => 'referenced_table'
    |
    | Example:
    |
    |   'nullable_foreign_keys' => [
    |       'category_id' => 'categories',
    |       'owner_id'    => 'users',
    |   ],
    |
    */

    'nullable_foreign_keys' => [
        //
    ],

];
