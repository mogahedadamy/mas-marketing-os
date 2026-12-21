<?php

namespace App\Http\Controllers;

use App\Modules\Agency\CommunityTriageService;
use App\Modules\Agency\CreativeBriefService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AgencyWorkbenchController
{
    public function generateCreativeBrief(Request $request, CreativeBriefService $service, int $draft): RedirectResponse
    {
        $data = $request->validate([
            'format' => ['nullable', 'string', Rule::in(CreativeBriefService::FORMATS)],
        ]);
        $service->generateForDraft($draft, (int) $request->user()->id, $data['format'] ?? 'single_visual');

        return back()->with('success', 'تم تجهيز الموجز البصري للمسودة.');
    }

    public function storeCommunityItem(Request $request, CommunityTriageService $service): RedirectResponse
    {
        $data = $request->validate([
            'platform' => ['nullable', 'string', 'in:linkedin,x,instagram,facebook'],
            'brand_slug' => ['nullable', 'string', 'max:64'],
            'author_label' => ['nullable', 'string', 'max:120'],
            'comment_text' => ['required', 'string', 'max:2000'],
        ]);
        $service->create((int) $request->user()->id, $data);

        return back()->with('success', 'تم تسجيل التعليق وتصنيفه محليًا للمراجعة البشرية.');
    }

    public function approveCommunityReply(Request $request, CommunityTriageService $service, int $item): RedirectResponse
    {
        $service->approve($item, (int) $request->user()->id);

        return back()->with('success', 'تم اعتماد الرد المقترح للنسخ اليدوي.');
    }

    public function copyCommunityReply(Request $request, CommunityTriageService $service, int $item): RedirectResponse
    {
        $service->markCopied($item, (int) $request->user()->id);

        return back()->with('success', 'تم تسجيل نسخ الرد المعتمد يدويًا دون إرسال خارجي.');
    }

    public function dismissCommunityItem(Request $request, CommunityTriageService $service, int $item): RedirectResponse
    {
        $service->dismiss($item, (int) $request->user()->id);

        return back()->with('success', 'تم تجاهل التعليق.');
    }
}
