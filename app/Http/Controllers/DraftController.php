<?php

namespace App\Http\Controllers;

use App\Modules\Approval\DraftDecisions;
use App\Modules\Publishing\RequestMockPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class DraftController
{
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
