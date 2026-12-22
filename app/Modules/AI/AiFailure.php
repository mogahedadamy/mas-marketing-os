<?php

namespace App\Modules\AI;

use Illuminate\Http\Client\RequestException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\RateLimitedException;
use RuntimeException;
use Throwable;

/** Only fixed, secret-free application messages cross the provider error boundary. */
final class AiFailure extends RuntimeException
{
    public const CONFIGURATION = 'إعدادات الذكاء الاصطناعي غير متطابقة مع المهمة. راجع المسؤول.';
    public const BUDGET = 'بلغت ميزانية المحاولات الشهرية حدّها. راجع إعدادات المزود قبل طلب جديد.';
    public const INVALID = 'تعذر التحقق من نتيجة الذكاء الاصطناعي. لم تُنشأ مسودة.';
    public const PROVIDER = 'تعذر إكمال طلب الذكاء الاصطناعي. لا إعادة إرسال تلقائي؛ راجع المسؤول.';
    public const UNCERTAIN = 'توقفت معالجة طلب الذكاء الاصطناعي دون تأكيد نتيجته. لا إعادة إرسال تلقائي.';
    public const REVIEW = 'طلبت المراجعة تعديل المحتوى قبل إنشاء مسودة للموافقة. أرسل طلباً جديداً بعد المراجعة.';
    public const SKILL = 'تعذّر التحقق من المهارة أو مراحل المهمة. راجع مسؤول النظام.';
    public const AUTH = 'رفض المزوّد مفتاح API أو الصلاحية (401/403). تأكد من صحة المفتاح ونوع المزوّد في الإعدادات.';
    public const CREDITS = 'رصيد الحساب لدى المزوّد غير كافٍ أو انتهى الاشتراك (402). راجع رصيدك لدى المزوّد.';
    public const MODEL_NOT_FOUND = 'معرّف النموذج غير متوفر لدى المزوّد (404). حدّث قائمة النماذج واختر نموذجًا صالحًا.';
    public const RATE_LIMIT = 'تجاوزت حد الطلبات المؤقت لدى المزوّد (429). انتظر قليلًا ثم أعد المحاولة.';
    public const SERVER_ERROR = 'خادم المزوّد يواجه عطلًا مؤقتًا (5xx). لم تتم إعادة الإرسال تلقائيًا.';

    public static function safeMessage(Throwable $exception): string
    {
        return $exception instanceof self && in_array($exception->getMessage(), [
            self::CONFIGURATION, self::BUDGET, self::INVALID, self::PROVIDER,
            self::UNCERTAIN, self::REVIEW, self::SKILL,
            self::AUTH, self::CREDITS, self::MODEL_NOT_FOUND, self::RATE_LIMIT, self::SERVER_ERROR,
        ], true) ? $exception->getMessage() : self::PROVIDER;
    }

    public static function fromProviderException(Throwable $exception): self
    {
        $cursor = $exception;
        for ($depth = 0; $cursor !== null && $depth < 4; $depth++, $cursor = $cursor->getPrevious()) {
            if ($cursor instanceof self) {
                return new self(self::safeMessage($cursor));
            }
            if ($cursor instanceof InvalidApiKeyException) {
                return new self(self::AUTH);
            }
            if ($cursor instanceof InsufficientCreditsException) {
                return new self(self::CREDITS);
            }
            if ($cursor instanceof RateLimitedException) {
                return new self(self::RATE_LIMIT);
            }
            if ($cursor instanceof RequestException && $cursor->response !== null) {
                $status = $cursor->response->status();

                return new self(match (true) {
                    in_array($status, [401, 403], true) => self::AUTH,
                    $status === 402 => self::CREDITS,
                    $status === 404 => self::MODEL_NOT_FOUND,
                    $status === 429 => self::RATE_LIMIT,
                    $status >= 500 => self::SERVER_ERROR,
                    default => self::PROVIDER,
                });
            }
        }

        return new self(self::PROVIDER);
    }
}
