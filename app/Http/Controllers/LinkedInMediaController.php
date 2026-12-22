<?php

namespace App\Http\Controllers;

use App\Modules\LinkedIn\MediaLibrary;
use Illuminate\Http\Request;

final class LinkedInMediaController
{
    public function store(Request $request, MediaLibrary $media)
    {
        $input = $request->validate(['file' => 'required|file|max:20480']);
        $media->save($request->user()->id, $input['file']);

        return back()->with('success', 'تم الحفظ في المكتبة الخاصة. اختر الملف لإرفاقه.');
    }

    public function show(Request $request, MediaLibrary $media, int $id)
    {
        $owner = $request->user()->id;
        abort_unless(\Illuminate\Support\Facades\DB::table('linkedin_media')->where(['id' => $id, 'user_id' => $owner])->exists(), 404);
        $item = $media->items($owner, [$id])[0];

        return response($media->read($owner, $item), 200, [
            'Content-Type' => $item['mime'], 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => $item['mime'] === 'application/pdf' ? 'attachment' : 'inline',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox',
        ]);
    }
}
