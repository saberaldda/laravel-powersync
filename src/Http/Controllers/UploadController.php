<?php

namespace Saberaldda\LaravelPowerSync\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Saberaldda\LaravelPowerSync\Facades\PowerSync;
use Saberaldda\LaravelPowerSync\Services\UploadProcessor;

class UploadController extends Controller
{
    public function __construct(protected UploadProcessor $processor) {}

    public function upload(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate($this->validationRules());

        // Authorize and resolve the tenant identifier.
        // Single-tenant: authorizeUploadWith() is not registered → returns null.
        // Multi-tenant:  callback throws to deny, or returns the tenant ID string.
        try {
            $tenantId = PowerSync::authorizeUpload($user, $request);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        }

        $operations = $request->input('operations');

        try {
            DB::beginTransaction();

            $results = $this->processor->process($operations, $tenantId, $user);

            DB::commit();

            return response()->json([
                'status'    => 'success',
                'processed' => count($results),
                'results'   => $results,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('PowerSync upload failed', [
                'user'       => $user->getAuthIdentifier(),
                'tenant'     => $tenantId ?? null,
                'operations' => count($operations),
                'error'      => $e->getMessage(),
            ]);

            // Return 5xx — PowerSync SDK retries on server errors.
            // Never return 4xx here: a 4xx permanently blocks the client queue.
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    protected function validationRules(): array
    {
        $allowedTables = array_keys(config('powersync.tables', []));

        $tableRule = ! empty($allowedTables)
            ? 'in:'.implode(',', $allowedTables)
            : 'string';

        return [
            'operations'         => 'required|array|min:1',
            'operations.*.op'    => 'required|string|in:INSERT,UPDATE,PUT,PATCH,DELETE',
            'operations.*.table' => ['required', 'string', $tableRule],
            'operations.*.id'    => 'required|string',
            'operations.*.data'  => 'nullable|array',
        ];
    }
}
