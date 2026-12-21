<?php

namespace App\Modules\Intent;

use App\Models\Conversation;
use LogicException;

final class LocalCoordinator
{
    public function __construct(private readonly OwnedWorkspaceStatus $status) {}

    public function reply(MessageIntent $intent, Conversation $conversation): string
    {
        // Local outcomes are deliberately labelled, do not impersonate an
        // external model, and do not invent personalized research or metrics.
        return match ($intent) {
            MessageIntent::Status => $this->status->reply((int) $conversation->user_id),
            MessageIntent::Advice => "إرشاد محلي مبدئي: ركّز على هدف واحد قابل للقياس، قدّم أمثلة واقعية من خبرتك، وراجع صحة المعلومات قبل اعتمادها. إذا كانت لديك مشكلة محددة، وضّح السياق والنتيجة المطلوبة. يمكنك طلب حالة مساحة العمل، إطار استراتيجية، أو تحديد مسار المحتوى لإنشاء مسودة.",
            MessageIntent::Clarify => 'لم يتضح نوع الطلب بعد. حدّد ما تريده: مسودة محتوى، إطار استراتيجية، حالة مساحة العمل، أو استشارة. يمكنك اختيار المسار المناسب في الدردشة. لم تُنشأ مهمة أو مسودة ولم يُرسل النص إلى مزوّد خارجي.',
            MessageIntent::Unsupported => 'هذا الطلب يتضمن إجراءً خارجياً أو إعداد حساب. لا ينفّذه مدير الوكالة من الدردشة. راجع إعدادات LinkedIn للربط. النشر والتفاعل الخارجي غير مفعّلين. إن أردت مسودة للمراجعة فقط، أعد صياغة الطلب وحدّد مسار المحتوى. لم يُرسل النص إلى مزوّد خارجي.',
            default => throw new LogicException('This message intent has no local handler.'),
        };
    }
}
