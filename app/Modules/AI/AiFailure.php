<?php

namespace App\Modules\AI;

use RuntimeException;
use Throwable;

/** Only fixed application messages cross the provider error boundary. */
final class AiFailure extends RuntimeException
{
    public const CONFIGURATION = 'إعدادات الذكاء الاصطناعي غير متطابقة مع المهمة. راجع المسؤول.';
    public const BUDGET = 'بلغت ميزانية المحاولات الشهرية حدّها. راجع إعدادات المزود قبل طلب جديد.';
    public const INVALID = 'تعذر التحقق من نتيجة الذكاء الاصطناعي. لم تُنشأ مسودة.';
    public const PROVIDER = 'تعذر إكمال طلب الذكاء الاصطناعي. لا إعادة إرسال تلقائي؛ راجع المسؤول.';
    public const UNCERTAIN = 'توقفت معالجة طلب الذكاء الاصطناعي دون تأكيد نتيجته. لا إعادة إرسال تلقائي.';
    public const REVIEW = 'طلبت المراجعة تعديل المحتوى قبل إنشاء مسودة للموافقة. أرسل طلباً جديداً بعد المراجعة.';
    public const SKILL = 'تعذّر التحقق من المهارة أو مراحل المهمة. راجع مسؤول النظام.';

    public static function safeMessage(Throwable $exception): string
    {
        return $exception instanceof self && in_array($exception->getMessage(), [
            self::CONFIGURATION, self::BUDGET, self::INVALID, self::PROVIDER, self::UNCERTAIN, self::REVIEW, self::SKILL,
        ], true) ? $exception->getMessage() : self::PROVIDER;
    }
}
