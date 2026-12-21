<?php

namespace App\Http\Controllers;

use App\Modules\Platforms\PlatformAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PlatformAccountController
{
    public function store(Request $request, PlatformAccountService $accounts): RedirectResponse
    {
        $accounts->create((int) $request->user()->id, $request->all());

        return back()->with('success', 'تم تسجيل الحساب الاجتماعي بنجاح.');
    }

    public function destroy(Request $request, PlatformAccountService $accounts, int $account): RedirectResponse
    {
        $accounts->delete((int) $request->user()->id, $account);

        return back()->with('success', 'تم حذف سجل الحساب الاجتماعي.');
    }
}
