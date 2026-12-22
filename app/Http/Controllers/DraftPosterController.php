<?php

namespace App\Http\Controllers;

use App\Models\Draft;
use App\Modules\Agency\LocalPosterRenderer;
use App\Modules\Agency\PosterDesignerService;
use App\Modules\AI\AiFailure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class DraftPosterController
{
    public function design(Request $request, PosterDesignerService $service, int $draft): RedirectResponse
    {
        $data = $request->validate([
            'dimensions' => ['nullable', 'string', Rule::in(array_keys(LocalPosterRenderer::DIMENSIONS))],
            'design_type' => ['nullable', 'string', Rule::in(PosterDesignerService::DESIGN_TYPES)],
            'language' => ['nullable', 'string', Rule::in(PosterDesignerService::LANGUAGES)],
            'design_notes' => ['nullable', 'string', 'max:400'],
        ]);

        try {
            $service->designForDraft($draft, (int) $request->user()->id, $data);
        } catch (AiFailure $failure) {
            return back()->with('error', AiFailure::safeMessage($failure));
        }

        return back()->with('success', 'تم إنتاج البوستر وتجهيز المنشور النهائي بالكابشن والهاشتاغات للمراجعة.');
    }

    public function show(Request $request, int $draft): Response
    {
        $owned = Draft::query()
            ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $request->user()->id))
            ->findOrFail($draft);

        if (! $owned->poster_path) {
            abort(404);
        }

        $safeName = basename($owned->poster_path);
        $fullPath = storage_path('app/posters/'.$safeName);
        if (! is_file($fullPath)) {
            abort(404);
        }

        return response((string) file_get_contents($fullPath), 200, [
            'Content-Type' => $owned->poster_mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
