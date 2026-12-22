<?php

namespace App\Http\Controllers;

use App\Modules\Providers\ProviderCatalog;
use App\Modules\Providers\ProviderConnectionVault;
use App\Modules\Providers\RoleModelRouter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class OrchestratorDelegationController
{
    public function storeConnection(Request $request, ProviderConnectionVault $vault): RedirectResponse
    {
        $validator = Validator::make($request->only(['label', 'provider_type', 'base_url', 'api_key', 'default_model']), [
            'label' => ['required', 'string', 'max:120'],
            'provider_type' => ['required', 'string', 'in:'.implode(',', ProviderCatalog::ids())],
            'base_url' => ['nullable', 'string', 'max:255'],
            'api_key' => ['required', 'string', 'max:512'],
            'default_model' => ['nullable', 'string', 'max:100'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }
        try {
            $vault->create((int) $request->user()->id, $validator->validated());
        } catch (ValidationException $failure) {
            return back()->withErrors($failure->errors());
        } catch (Throwable) {
            return back()->with('error', 'تعذّر حفظ اتصال المزوّد.');
        }

        return back()->with('success', 'تم حفظ اتصال المزوّد في الخزنة المشفّرة.');
    }

    public function destroyConnection(Request $request, ProviderConnectionVault $vault, int $connection): RedirectResponse
    {
        $vault->delete((int) $request->user()->id, $connection);

        return back()->with('success', 'تم حذف الاتصال وفك ارتباطه من الأدوار.');
    }

    public function discoverConnectionModels(Request $request, ProviderConnectionVault $vault, int $connection): JsonResponse
    {
        try {
            return response()->json($vault->discoverModels((int) $request->user()->id, $connection));
        } catch (ValidationException $failure) {
            return response()->json([
                'message' => collect($failure->errors())->flatten()->first() ?: 'تعذّر جلب النماذج.',
                'errors' => $failure->errors(),
            ], 422);
        } catch (Throwable) {
            return response()->json(['message' => 'تعذّر الاتصال بالمزوّد لجلب النماذج.'], 502);
        }
    }

    public function saveRoute(Request $request, RoleModelRouter $router): RedirectResponse
    {
        $data = $request->validate([
            'role_key' => ['required', 'string', 'max:32'],
            'connection_id' => ['nullable', 'integer', 'min:1'],
            'model' => ['nullable', 'string', 'max:100'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);
        try {
            $router->saveRoute(
                (int) $request->user()->id,
                $data['role_key'],
                isset($data['connection_id']) ? (int) $data['connection_id'] : null,
                $data['model'] ?? null,
                (bool) ($data['is_enabled'] ?? true),
            );
        } catch (ValidationException $failure) {
            return back()->withErrors($failure->errors());
        }

        return back()->with('success', 'تم تحديث توكيل المودل للقسم بنجاح.');
    }
}
