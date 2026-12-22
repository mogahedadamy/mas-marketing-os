<?php

namespace App\Http\Controllers;

use App\Modules\Approval\DraftDecisions;
use App\Modules\Approval\EditDraft;
use App\Modules\Publishing\RequestMockPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class DraftController
{
    public function edit(Request $request, EditDraft $editor, int $draft): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'media' => ['sometimes', 'array', 'max:10'],
            'media.*' => ['integer', 'min:1', 'distinct'],
            'content' => ['required', 'string', 'max:5000'],
            'caption' => ['nullable', 'string', 'max:2200'],
            'hashtags' => ['nullable'],
            'destination_platform' => ['nullable', 'string', 'in:linkedin,x,instagram,facebook'],
            'execution_mode' => ['nullable', 'in:mock,linkedin_api,manual'],
            'destination_account_key' => ['nullable', 'string', 'max:120'],
            'scheduled_for' => ['nullable', 'string', 'max:40'],
            'schedule_timezone' => ['nullable', 'string', 'max:64'],
            'change_note' => ['nullable', 'string', 'max:160'],
        ]);

        $conversation = $editor->update($draft, (int) $request->user()->id, $data);

        return redirect()->route('dashboard', ['conversation' => $conversation])
            ->with('success', 'تم حفظ نسخة جديدة من المسودة. يلزم اعتماد النسخة الجديدة قبل أي نشر أو جدولة.');
    }

    public function approve(Request $request, DraftDecisions $decisions, int $draft): RedirectResponse
    {
        $conversation = $decisions->approve($draft, (int) $request->user()->id, $this->revision($request));

        return redirect()->route('dashboard', ['conversation' => $conversation])
            ->with('success', 'تم اعتماد نسخة المسودة الحالية.');
    }

    public function reject(Request $request, DraftDecisions $decisions, int $draft): RedirectResponse
    {
        $conversation = $decisions->reject($draft, (int) $request->user()->id, $this->revision($request));

        return redirect()->route('dashboard', ['conversation' => $conversation])
            ->with('success', 'تم رفض المسودة.');
    }

    public function mockPublish(Request $request, RequestMockPublication $publisher, int $draft): RedirectResponse
    {
        $conversation = $publisher->request($draft, (int) $request->user()->id, $this->revision($request));

        return redirect()->route('dashboard', ['conversation' => $conversation])
            ->with('success', 'طلب محاكاة النشر مسجل؛ لا يتم النشر على أي منصة خارجية.');
    }

    private function revision(Request $request): int
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1', 'max:2147483647']]);

        return (int) $data['revision'];
    }
}
