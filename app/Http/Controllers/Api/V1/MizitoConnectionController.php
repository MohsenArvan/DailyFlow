<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mizito\SyncTasksRequest;
use App\Http\Requests\Mizito\TestConnectionRequest;
use App\Integrations\Mizito\ManageMizitoConnection;
use App\Integrations\Mizito\MizitoConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

class MizitoConnectionController extends Controller
{
    public function show(Request $request, ManageMizitoConnection $connection): JsonResponse
    {
        return response()->json($connection->settings($request->user()));
    }

    public function test(TestConnectionRequest $request, ManageMizitoConnection $connection): JsonResponse
    {
        try {
            return response()->json($connection->test($request->user(), $request->validated('mizito_token')));
        } catch (MizitoConnectionException $error) {
            return response()->json(['message' => $error->getMessage()], $error->httpStatus);
        }
    }

    public function sync(SyncTasksRequest $request, ManageMizitoConnection $connection): JsonResponse
    {
        $destination = $request->validated('local_project_id');

        try {
            return response()->json($connection->sync(
                $request->user(),
                $request->validated('source_project_id'),
                $destination === null ? null : (int) $destination,
            ));
        } catch (MizitoConnectionException $error) {
            return response()->json(['message' => $error->getMessage()], $error->httpStatus);
        } catch (RuntimeException) {
            return response()->json(['message' => 'همگام‌سازی کامل نشد. داده‌های پروژه و وضعیت دیتابیس را بررسی کنید.'], 502);
        }
    }

    public function destroy(Request $request, ManageMizitoConnection $connection): Response
    {
        $connection->disconnect($request->user());

        return response()->noContent();
    }
}
