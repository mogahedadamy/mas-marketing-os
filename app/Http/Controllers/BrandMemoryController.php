<?php

namespace App\Http\Controllers;

use App\Modules\BrandMemory\BrandMemory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class BrandMemoryController
{
    public function update(Request $request, BrandMemory $memory): RedirectResponse
    {
        try {
            $memory->save($request->user(), $request->all());
        } catch (ValidationException $failure) {
            // Avoid flashing possible credential-like submitted values into the session.
            return redirect()->back()->withErrors($failure->errors());
        }

        return redirect()->back()->with('success', 'تم حفظ ذاكرة العلامة.');
    }
}
