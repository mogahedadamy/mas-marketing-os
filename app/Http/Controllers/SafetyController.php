<?php

namespace App\Http\Controllers;

use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class SafetyController
{
    public function toggleKillSwitch(Request $request, GlobalKillSwitch $killSwitch): RedirectResponse
    {
        $data = $request->validate([
            'paused' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:240'],
        ]);

        $ownerId = (int) $request->user()->id;
        if ($data['paused']) {
            $killSwitch->pause($ownerId, $data['reason'] ?? null);

            return back()->with('success', 'تم تفعيل مفتاح الإيقاف العام. جميع العمليات الخارجية متوقفة، والعمليات المتراكمة لن تُرسل تلقائيًا عند الاستئناف.');
        }

        $killSwitch->resume($ownerId);

        return back()->with('success', 'تم استئناف العمليات الخارجية. المهام الموقوفة أو الفائتة تحتاج مراجعة وإعادة جدولة يدوية.');
    }

    public function updateTimezone(Request $request, GlobalKillSwitch $killSwitch): RedirectResponse
    {
        $data = $request->validate([
            'timezone' => ['required', 'string', 'max:64'],
        ]);

        $killSwitch->updateTimezone((int) $request->user()->id, $data['timezone']);

        return back()->with('success', 'تم حفظ المنطقة الزمنية المعتمدة للجدولة.');
    }
}
