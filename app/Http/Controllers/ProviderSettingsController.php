<?php

namespace App\Http\Controllers;

use App\Modules\Providers\ProviderCatalog;
use App\Modules\Providers\ProviderManagement;
use App\Modules\Providers\ProviderModelDiscovery;
use App\Modules\Providers\ProviderPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ProviderSettingsController
{
    public function models(Request $request, ProviderModelDiscovery $discovery): JsonResponse
    {
        $validator = Validator::make($request->only(['provider', 'api_key']), [
            'provider' => ['required', 'string', 'in:'.implode(',', ProviderCatalog::ids())],
            'api_key' => ['nullable', 'string', 'max:512'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first() ?: 'بيانات طلب جلب النماذج غير صالحة.',
                'errors' => $validator->errors(),
            ], 422);
        }
        $data = $validator->validated();
        $rawKey = isset($data['api_key']) && trim($data['api_key']) !== '' ? trim($data['api_key']) : null;

        try {
            return response()->json($discovery->discover($request->user()->id, $data['provider'], $rawKey));
        } catch (ValidationException $failure) {
            return response()->json([
                'message' => collect($failure->errors())->flatten()->first() ?: 'تعذّر التحقق من المفتاح.',
                'errors' => $failure->errors(),
            ], 422);
        } catch (Throwable) {
            return response()->json(['message' => 'تعذّر جلب النماذج حالياً.'], 502);
        }
    }

    public function update(Request $request, ProviderManagement $management): RedirectResponse
    {
        // Never use validate()/withInput() here; even on invalid input the API
        // key must not become Laravel session old-input or Inertia props.
        $validator = Validator::make($request->only([
            'enabled', 'provider', 'model', 'monthly_request_limit', 'monthly_budget_cents', 'per_request_cents', 'key_action', 'api_key', 'expected_revision',
        ]), [
            'enabled' => ['required', 'boolean'],
            'provider' => ['nullable', 'string', 'in:'.implode(',', ProviderCatalog::ids())],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'model' => ['nullable', 'string', 'max:100'],
            'monthly_request_limit' => ['required', 'integer', 'min:0', 'max:'.ProviderPolicy::MAX_REQUESTS],
            'monthly_budget_cents' => ['required', 'integer', 'min:0', 'max:'.ProviderPolicy::MAX_CENTS],
            'per_request_cents' => ['required', 'integer', 'min:0', 'max:'.ProviderPolicy::MAX_CENTS],
            'key_action' => ['required', 'in:keep,replace,remove'],
            'api_key' => ['nullable', 'string', 'max:512'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }
        $data = $validator->validated();
        if ($data['key_action'] !== 'replace' && ! empty($data['api_key'])) {
            return back()->withErrors(['api_key' => 'اختر استبدال المفتاح صراحةً.']);
        }
        try {
            $management->update($request->user()->id, $data);
        } catch (ValidationException $failure) {
            return back()->withErrors($failure->errors());
        } catch (Throwable) {
            // Avoid returning/logging exception traces that could contain secret input.
            return back()->withErrors(['enabled' => 'تعذّر حفظ إعدادات المزود.']);
        }

        return back()->with('success', 'تم حفظ إعدادات المزود والميزانية.');
    }
}
