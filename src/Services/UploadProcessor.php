<?php

namespace Saberaldda\LaravelPowerSync\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Saberaldda\LaravelPowerSync\PowerSyncManager;

class UploadProcessor
{
    /** @var array<string, array<string, bool>> */
    protected array $columnCache = [];

    public function __construct(protected PowerSyncManager $manager) {}

    /**
     * Process a batch of CRUD operations and return per-operation results.
     *
     * @param  array       $operations  Validated array of op/table/id/data objects
     * @param  string|null $tenantId    Active tenant identifier (null = single-tenant)
     * @param  mixed       $user        Authenticated user
     */
    public function process(array $operations, ?string $tenantId, $user): array
    {
        $tables        = config('powersync.tables', []);
        $tenantColumn  = config('powersync.tenant_column');
        $nullableFks   = config('powersync.nullable_foreign_keys', []);

        $results = [];

        foreach ($operations as $operation) {
            $results[] = $this->processOperation(
                $operation,
                $tenantId,
                $user,
                $tables,
                $tenantColumn,
                $nullableFks,
            );
        }

        return $results;
    }

    // -------------------------------------------------------------------------
    // Single operation dispatch
    // -------------------------------------------------------------------------

    protected function processOperation(
        array $operation,
        ?string $tenantId,
        $user,
        array $tables,
        ?string $tenantColumn,
        array $nullableFks,
    ): array {
        $table = $operation['table'];
        $op    = strtoupper($operation['op']);
        $id    = $operation['id'];
        $data  = $operation['data'] ?? [];

        $tableConfig = $tables[$table] ?? null;
        $modelClass  = $tableConfig['model'] ?? null;

        if (! $modelClass) {
            return $this->result($table, $id, $op, 'skipped_unsupported_table');
        }

        // Config overrides (e.g. force status = pending on every write)
        if (! empty($tableConfig['overrides'])) {
            $data = array_merge($data, $tableConfig['overrides']);
        }

        // Developer-registered before-upsert hook for this table
        $data = $this->manager->runTableHook($table, $data, $id, $op);

        if ($op === 'DELETE') {
            return $this->delete($modelClass, $id, $tenantId, $tenantColumn, $user);
        }

        // PATCH on a row that doesn't exist server-side: nothing to patch.
        // Skipping cleanly lets the rest of the batch succeed.
        if ($op === 'PATCH') {
            if (! $this->queryIncludingTrashed($modelClass)->where('id', $id)->exists()) {
                Log::info('PowerSync PATCH on missing record — skipped', [
                    'table'  => $table,
                    'id'     => $id,
                    'fields' => array_keys($data),
                ]);
                return $this->result($table, $id, $op, 'skipped_missing_for_patch');
            }
        }

        // Conflict resolution: INSERT that matches a composite unique key → UPDATE.
        $conflictKeys = $tableConfig['conflict_keys'] ?? null;
        if ($op === 'INSERT' && $conflictKeys) {
            $existingId = $this->findByConflictKeys($modelClass, $data, $conflictKeys);
            if ($existingId) {
                Log::info('PowerSync conflict resolution: INSERT → UPDATE', [
                    'table'         => $table,
                    'original_id'   => $id,
                    'existing_id'   => $existingId,
                    'conflict_keys' => $conflictKeys,
                ]);
                $id = $existingId;
                $op = 'UPDATE';
            }
        }

        return $this->upsert(
            $modelClass, $id, $data, $op,
            $tenantId, $tenantColumn, $user, $nullableFks,
        );
    }

    // -------------------------------------------------------------------------
    // Upsert (INSERT / UPDATE / PUT / PATCH)
    // -------------------------------------------------------------------------

    protected function upsert(
        string $modelClass,
        string $id,
        array $data,
        string $op,
        ?string $tenantId,
        ?string $tenantColumn,
        $user,
        array $nullableFks,
    ): array {
        $existingRow = $this->queryIncludingTrashed($modelClass)->where('id', $id)->first();
        $exists      = $existingRow !== null;
        $tableName   = (new $modelClass)->getTable();

        // Cross-tenant guard: block writes that would hijack a row owned by a
        // different tenant. Skips the single op rather than rolling back the batch.
        if ($tenantId && $tenantColumn && $exists
            && isset($existingRow->{$tenantColumn})
            && $existingRow->{$tenantColumn} !== null
            && $existingRow->{$tenantColumn} !== $tenantId
        ) {
            Log::warning('PowerSync cross-tenant write blocked', [
                'table'          => $tableName,
                'id'             => $id,
                'request_tenant' => $tenantId,
                'row_tenant'     => $existingRow->{$tenantColumn},
                'user'           => $user->getAuthIdentifier(),
                'op'             => $op,
            ]);
            return $this->result($tableName, $id, $op, 'skipped_cross_tenant');
        }

        // UPDATE on a missing row (created + mutated offline before first sync,
        // or deleted server-side) → synthesise a new row from the payload.
        if ($op === 'UPDATE' && ! $exists) {
            Log::info('PowerSync UPDATE on missing record — creating from payload', [
                'table' => $tableName,
                'id'    => $id,
            ]);
            $op = 'INSERT';
        }

        // Duplicate INSERT (retry, or row exists soft-deleted) → UPDATE instead
        // of triggering a PK collision.
        if ($op === 'INSERT' && $exists) {
            $op = 'UPDATE';
        }

        $model = new $modelClass;

        // Only write columns that exist in the table (client may send extras)
        $data['id'] = $id;
        $filtered   = [];
        foreach ($data as $key => $value) {
            if ($this->hasColumn($model, $key)) {
                $filtered[$key] = $value;
            }
        }

        // Force tenant column to prevent client from changing ownership
        if ($tenantId && $tenantColumn && $this->hasColumn($model, $tenantColumn)) {
            $filtered[$tenantColumn] = $tenantId;
        }

        // Audit fields
        $userId = $user->getAuthIdentifier();
        if ($this->hasColumn($model, 'created_by')) {
            $filtered['created_by'] = $filtered['created_by'] ?? $userId;
        }
        if ($this->hasColumn($model, 'updated_by')) {
            $filtered['updated_by'] = $userId;
        }

        // Nullify FKs pointing at records that don't exist yet (sync ordering).
        // The client will re-upload with the correct value once the referenced
        // row arrives, or the app can handle nulls gracefully.
        foreach ($nullableFks as $fkColumn => $referencedTable) {
            if (! empty($filtered[$fkColumn]) && $this->hasColumn($model, $fkColumn)) {
                if (! DB::table($referencedTable)->where('id', $filtered[$fkColumn])->exists()) {
                    Log::warning('PowerSync FK resolution: nullified missing reference', [
                        'table'      => $tableName,
                        'record_id'  => $id,
                        'fk_column'  => $fkColumn,
                        'fk_value'   => $filtered[$fkColumn],
                        'ref_table'  => $referencedTable,
                    ]);
                    $filtered[$fkColumn] = null;
                }
            }
        }

        // Decode JSON-string columns that were stored as TEXT in SQLite.
        // The mobile app uploads them as already-encoded strings; if Eloquent's
        // json/array cast runs json_encode() on a string, the value gets
        // double-encoded. Decode first so casts work correctly.
        $casts = $model->getCasts();
        foreach ($filtered as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            $cast = $casts[$key] ?? null;
            if (! in_array($cast, ['json', 'array', 'object', 'collection'], true)) {
                continue;
            }
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $filtered[$key] = $decoded;
            }
        }

        try {
            $this->queryIncludingTrashed($modelClass)->updateOrCreate(['id' => $id], $filtered);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            Log::warning('PowerSync upsert hit unique constraint', [
                'table' => $tableName,
                'id'    => $id,
                'op'    => $op,
            ]);
            return $this->result($tableName, $id, $op, 'skipped_duplicate');
        }

        return $this->result($tableName, $id, $op, 'success');
    }

    // -------------------------------------------------------------------------
    // Delete
    // -------------------------------------------------------------------------

    protected function delete(
        string $modelClass,
        string $id,
        ?string $tenantId,
        ?string $tenantColumn,
        $user,
    ): array {
        $tableName = (new $modelClass)->getTable();
        $model     = $this->queryIncludingTrashed($modelClass)->where('id', $id)->first();

        if (! $model) {
            return $this->result($tableName, $id, 'DELETE', 'skipped_not_found');
        }

        // Cross-tenant guard for deletes
        if ($tenantId && $tenantColumn
            && isset($model->{$tenantColumn})
            && $model->{$tenantColumn} !== null
            && $model->{$tenantColumn} !== $tenantId
        ) {
            Log::warning('PowerSync cross-tenant delete blocked', [
                'table'          => $tableName,
                'id'             => $id,
                'request_tenant' => $tenantId,
                'row_tenant'     => $model->{$tenantColumn},
                'user'           => $user->getAuthIdentifier(),
            ]);
            return $this->result($tableName, $id, 'DELETE', 'skipped_cross_tenant');
        }

        $model->delete();

        return $this->result($tableName, $id, 'DELETE', 'success');
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    protected function findByConflictKeys(string $modelClass, array $data, array $conflictKeys): ?string
    {
        $query = $this->queryIncludingTrashed($modelClass);

        foreach ($conflictKeys as $key) {
            if (empty($data[$key])) {
                return null;
            }
            $query->where($key, $data[$key]);
        }

        return $query->value('id');
    }

    /**
     * Build a query that includes soft-deleted rows when the model uses SoftDeletes.
     * PowerSync uploads frequently target rows that have been soft-deleted
     * server-side, so the default global scope would hide them.
     */
    protected function queryIncludingTrashed(string $modelClass): \Illuminate\Database\Eloquent\Builder
    {
        if (in_array(
            \Illuminate\Database\Eloquent\SoftDeletes::class,
            class_uses_recursive($modelClass),
            true
        )) {
            return $modelClass::withTrashed();
        }

        return $modelClass::query();
    }

    protected function hasColumn($model, string $column): bool
    {
        $table = $model->getTable();

        if (! isset($this->columnCache[$table])) {
            $this->columnCache[$table] = [];
        }

        if (! array_key_exists($column, $this->columnCache[$table])) {
            $this->columnCache[$table][$column] = $model->getConnection()
                ->getSchemaBuilder()
                ->hasColumn($table, $column);
        }

        return $this->columnCache[$table][$column];
    }

    protected function result(string $table, string $id, string $op, string $status): array
    {
        return compact('table', 'id', 'op', 'status');
    }
}
