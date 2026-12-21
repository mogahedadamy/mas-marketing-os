<?php

namespace App\Http\Controllers;

use App\Modules\BrandMemory\BrandCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class BrandCatalogController
{
    public function store(Request $request, BrandCatalog $catalog): RedirectResponse
    {
        try {
            $catalog->create($request->user(), $request->all());
        } catch (ValidationException $failure) {
            return back()->withErrors($failure->errors());
        }

        return back()->with('success', 'تمت إضافة العلامة الجديدة بذاكرة معزولة.');
    }

    public function update(Request $request, BrandCatalog $catalog, int $brand): RedirectResponse
    {
        try {
            $catalog->update($request->user(), $brand, $request->all());
        } catch (ValidationException $failure) {
            return back()->withErrors($failure->errors());
        }

        return back()->with('success', 'تم تحديث بيانات العلامة.');
    }

    public function destroy(Request $request, BrandCatalog $catalog, int $brand): RedirectResponse
    {
        $catalog->delete($request->user(), $brand);

        return back()->with('success', 'تم حذف العلامة.');
    }
}
