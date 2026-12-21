<?php

namespace App\Http\Controllers;

use App\Modules\Analytics\PostAnalyticsService;
use App\Modules\Publishing\ManageSchedule;
use App\Modules\Publishing\SchedulePublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PublicationController
{
    public function schedule(Request $request, SchedulePublication $scheduler, int $draft): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);

        $publication = $scheduler->enqueue($draft, (int) $request->user()->id, (int) $data['revision']);
        $conversationId = (int) $publication->draft->run->conversation_id;

        $notice = $publication->status === 'scheduled'
            ? 'تمت جدولة النسخة المعتمدة وستُنفّذ عند حلول موعدها مع إعادة التحقق من الصلاحيات والإيقاف العام.'
            : ($publication->execution_mode === 'mock'
                ? 'تم إدراج محاكاة النشر للتنفيذ الفوري؛ لا يُرسل محتوى إلى LinkedIn.'
                : 'تم إدراج النشر الرسمي للتنفيذ بعد التحقق من الموافقة والصلاحيات.');

        return redirect()->route('dashboard', ['conversation' => $conversationId])->with('success', $notice);
    }

    public function reschedule(Request $request, ManageSchedule $manager, int $publication): RedirectResponse
    {
        $data = $request->validate([
            'scheduled_for' => ['required', 'string', 'max:40'],
            'schedule_timezone' => ['required', 'string', 'max:64'],
        ]);

        $conversationId = $manager->reschedule(
            $publication,
            (int) $request->user()->id,
            $data['scheduled_for'],
            $data['schedule_timezone'],
        );

        return redirect()->route('dashboard', ['conversation' => $conversationId])
            ->with('success', 'تم تعديل الموعد وإلغاء الجدولة السابقة. يرجى مراجعة النسخة الجديدة واعتمادها قبل التنفيذ.');
    }

    public function cancel(Request $request, ManageSchedule $manager, int $publication): RedirectResponse
    {
        $conversationId = $manager->cancel($publication, (int) $request->user()->id);

        return redirect()->route('dashboard', ['conversation' => $conversationId])
            ->with('success', 'تم إلغاء عملية النشر قبل الإرسال.');
    }

    public function manualCopy(Request $request, ManageSchedule $manager, int $draft): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);

        $conversationId = $manager->recordManualCopy($draft, (int) $request->user()->id, (int) $data['revision']);

        return redirect()->route('dashboard', ['conversation' => $conversationId])
            ->with('success', 'سُجّل النسخ اليدوي في سجل التدقيق؛ لم يُسجّل هذا كمنشور خارجي عبر LinkedIn.');
    }

    public function syncAnalytics(Request $request, PostAnalyticsService $analytics, int $publication): RedirectResponse
    {
        $analytics->syncPublication($publication, (int) $request->user()->id);

        return back()->with('success', 'تم تحديث إحصاءات المنشور من LinkedIn.');
    }
}
