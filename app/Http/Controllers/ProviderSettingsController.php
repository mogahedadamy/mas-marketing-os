<?php

namespace App\Http\Controllers;

use App\Modules\Providers\ProviderManagement;
use App\Modules\Providers\ProviderPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ProviderSettingsController
{
    public function update(Request $request, ProviderManagement $management): RedirectResponse
    {
        // Never use validate()/withInput() here; even on invalid input the API
        // key must not become Laravel session old-input or Inertia props.
        $validator = Validator::make($request->only([
            'enabled', 'model', 'monthly_request_limit', 'monthly_budget_cents', 'per_request_cents', 'key_action', 'api_key', 'expected_revision',
        ]), [
            'enabled' => ['required', 'boolean'],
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
