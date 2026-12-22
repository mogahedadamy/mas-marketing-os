<?php

namespace App\Modules\LinkedIn;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Official LinkedIn Posts API adapter (POST https://api.linkedin.com/rest/posts).
 * Reviewed against Microsoft Learn Posts API & Versioning docs on 2026-12-21.
 * Never logs tokens, never follows redirects, never retries uncertain calls.
 */
final class LinkedInPublisher
{
    private const ENDPOINT = 'https://api.linkedin.com/rest/posts';

    private const POST_URN_PATTERN = '/^urn:li:(share|ugcPost):[A-Za-z0-9:_-]{1,120}$/D';

    // Drafts always store literal text. Escape once at the Rest.li boundary.
    public static function commentary(string $text): string
    {
        return addcslashes($text, '\\|{}@[]()<>#*~_');
    }

    public function publishText(
        #[\SensitiveParameter] string $accessToken,
        string $authorUrn,
        string $commentary,
        ?string $media = null,
    ): LinkedInPublishResult {
        if (! preg_match('/^urn:li:(person:[A-Za-z0-9_-]+|organization:[1-9][0-9]*)$/D', $authorUrn) || trim($commentary) === '') {
            return new LinkedInPublishResult(
                LinkedInPublishResult::FAILED,
                null,
                failureCode: 'invalid_payload',
                safeMessage: 'بيانات المنشور أو معرّف الحساب غير صالحة قبل الإرسال.',
            );
        }

        $version = (string) config('linkedin.api_version', '202611');

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->asJson()
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(15)
                ->withHeaders([
                    'LinkedIn-Version' => $version,
                    'X-Restli-Protocol-Version' => '2.0.0',
                ])
                ->post(self::ENDPOINT, [
                    'author' => $authorUrn,
                    ...($media ? ['content' => ['media' => ['id' => $media]]] : []),
                    'commentary' => self::commentary($commentary),
                    'visibility' => 'PUBLIC',
                    'distribution' => [
                        'feedDistribution' => 'MAIN_FEED',
                        'targetEntities' => [],
                        'thirdPartyDistributionChannels' => [],
                    ],
                    'lifecycleState' => 'PUBLISHED',
                    'isReshareDisabledByAuthor' => false,
                ]);
        } catch (ConnectionException) {
            return new LinkedInPublishResult(
                LinkedInPublishResult::UNCERTAIN,
                null,
                failureCode: 'network_uncertain',
                safeMessage: 'انقطع الاتصال أو انتهت المهلة بعد إرسال الطلب؛ النتيجة غير مؤكدة. تحقق من حساب LinkedIn قبل أي إعادة نشر.',
            );
        } catch (Throwable) {
            return new LinkedInPublishResult(
                LinkedInPublishResult::UNCERTAIN,
                null,
                failureCode: 'transport_uncertain',
                safeMessage: 'تعذر تأكيد استجابة LinkedIn بعد الإرسال؛ أُوقفت الإعادة التلقائية منعًا للتكرار.',
            );
        }

        $status = $response->status();

        if ($status === 201) {
            $postId = trim((string) $response->header('x-restli-id'));
            if ($postId !== '' && preg_match(self::POST_URN_PATTERN, $postId) === 1) {
                return new LinkedInPublishResult(
                    LinkedInPublishResult::SUCCEEDED,
                    201,
                    postId: $postId,
                    postUrl: 'https://www.linkedin.com/feed/update/'.rawurlencode($postId).'/',
                );
            }

            return new LinkedInPublishResult(
                LinkedInPublishResult::UNCERTAIN,
                201,
                failureCode: 'invalid_response',
                safeMessage: 'عادت استجابة 201 دون معرّف منشور رسمي صالح (x-restli-id)؛ تحقق يدويًا قبل الإعادة.',
            );
        }

        if ($status === 401) {
            return new LinkedInPublishResult(
                LinkedInPublishResult::FAILED,
                401,
                failureCode: 'unauthorized',
                safeMessage: 'رفضت LinkedIn رمز الوصول (401). جدّد الربط ثم أعد الجدولة أو استخدم النسخ اليدوي.',
            );
        }

        if ($status === 403) {
            return new LinkedInPublishResult(
                LinkedInPublishResult::FAILED,
                403,
                failureCode: 'forbidden',
                safeMessage: 'رفضت LinkedIn العملية لغياب صلاحية النشر المطلوبة (403). استخدم النسخ اليدوي.',
            );
        }

        if ($status === 429) {
            return new LinkedInPublishResult(
                LinkedInPublishResult::RATE_LIMITED,
                429,
                failureCode: 'rate_limited',
                safeMessage: 'بلغت حدود المعدل في LinkedIn (429)؛ سيتم تأجيل المحاولة وفق Retry-After.',
                retryAfterSeconds: $this->parseRetryAfter($response->header('Retry-After')),
            );
        }

        if ($status >= 300 && $status < 400) {
            return new LinkedInPublishResult(
                LinkedInPublishResult::UNCERTAIN,
                $status,
                failureCode: 'redirect_refused',
                safeMessage: 'تم رفض إعادة توجيه غير متوقعة من واجهة النشر؛ تحقق يدويًا قبل الإعادة.',
            );
        }

        if ($status >= 500) {
            return new LinkedInPublishResult(
                LinkedInPublishResult::UNCERTAIN,
                $status,
                failureCode: 'server_uncertain',
                safeMessage: "أعادت LinkedIn خطأ خادم ({$status}) بعد الإرسال؛ أُوقفت الإعادة التلقائية حتى التحقق.",
            );
        }

        return new LinkedInPublishResult(
            LinkedInPublishResult::FAILED,
            $status,
            failureCode: 'client_rejected',
            safeMessage: "رفضت LinkedIn الطلب ({$status}). راجع المحتوى والإعدادات أو استخدم النسخ اليدوي.",
        );
    }

    public function parseRetryAfter(?string $header): int
    {
        if (is_string($header) && ctype_digit(trim($header))) {
            return max(60, min(2147483647, (int) trim($header)));
        }
        if ($header && ($date = strtotime($header)) !== false) {
            return max(60, $date - now()->timestamp);
        }

        return 300;
    }
}
