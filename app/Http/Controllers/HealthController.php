<?php

namespace App\Http\Controllers;

use App\Modules\Operations\SystemReadiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HealthController
{
    public function public(SystemReadiness $readiness): JsonResponse
    {
        $payload = $readiness->publicHealth();

        return response()->json($payload, $payload['status'] === 'ok' ? 200 : 503);
    }

    public function readiness(Request $request, SystemReadiness $readiness): JsonResponse
    {
        $payload = $readiness->inspect((int) $request->user()->id);

        return response()->json($payload, $payload['ok'] ? 200 : 503);
    }
}
