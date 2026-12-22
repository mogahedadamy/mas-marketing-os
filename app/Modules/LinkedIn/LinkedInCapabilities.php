<?php

namespace App\Modules\LinkedIn;

use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class LinkedInCapabilities
{
    public const DOCS_REVIEWED_AT = '2026-12-21';

    public function __construct(
        private readonly LinkedInOAuth $oauth,
        private readonly GlobalKillSwitch $killSwitch,
    ) {}

    public function matrix(int $ownerId): array
    {
        $state = $this->connectionState($ownerId);
        $paused = $this->killSwitch->isPaused($ownerId);
        $publishCheck = $this->evaluatePublish($state, $paused);
        $analyticsCheck = $this->evaluateAnalytics($state, $paused);

        return [
            'reviewed_at' => self::DOCS_REVIEWED_AT,
            'api_version' => (string) config('linkedin.api_version', '202611'),
            'granted_scopes' => $state['scopes'],
            'items' => [
                [
                    'key' => 'identity',
                    'label' => 'هوية الحساب الشخصي',
                    'status' => $state['connected'] ? 'supported' : 'needs_permission',
                    'required_scopes' => ['openid', 'profile'],
                    'note' => $state['connected']
                        ? 'الهوية مرتبطة للتعريف بالحساب الشخصي فقط؛ لا تمنح صلاحية نشر.'
                        : 'يتطلب إعداد تطبيق LinkedIn وربط الهوية عبر openid وprofile.',
                    'doc_url' => 'https://learn.microsoft.com/en-us/linkedin/consumer/integrations/self-serve/sign-in-with-linkedin-v2',
                ],
                [
                    'key' => 'publish_text',
                    'label' => 'نشر منشور نصي رسمي',
                    'status' => $publishCheck['status'],
                    'required_scopes' => ['w_member_social'],
                    'note' => $publishCheck['reason'],
                    'doc_url' => 'https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api',
                ],
                [
                    'key' => 'analytics_read',
                    'label' => 'قراءة تحليلات المنشورات الشخصية',
                    'status' => $analyticsCheck['status'],
                    'required_scopes' => ['r_member_postAnalytics'],
                    'note' => $analyticsCheck['reason'],
                    'doc_url' => 'https://learn.microsoft.com/en-us/linkedin/marketing/community-management/members/post-statistics',
                ],
                [
                    'key' => 'comments_reply',
                    'label' => 'الرد على التعليقات والرسائل',
                    'status' => 'manual_only',
                    'required_scopes' => ['r_member_social'],
                    'note' => 'يدوي فقط: الردود الحساسة تبقى للمراجعة البشرية والصلاحية مقيّدة ببرامج معتمدة.',
                    'doc_url' => 'https://learn.microsoft.com/en-us/linkedin/marketing/community-management/community-management-overview',
                ],
                [
                    'key' => 'bulk_automation',
                    'label' => 'الأتمتة الجماعية أو التحايل على القيود',
                    'status' => 'blocked',
                    'required_scopes' => [],
                    'note' => 'محظور بموجب سياسة الامتثال (D-005 / D-009): يُستخدم API الرسمي فقط دون scraping أو تفاعل وهمي.',
                    'doc_url' => 'https://www.linkedin.com/help/linkedin/answer/a1341387/',
                ],
            ],
        ];
    }

    public function personalDestination(int $owner): string
    {
        $author = $this->credentialsForAuthorizedCall($owner)['author_urn'] ?? 'unlinked';

        return 'linkedin:personal:'.hash_hmac('sha256', $author, config('app.key'));
    }

    public function canPublish(int $ownerId, string $destination = 'linkedin:personal'): array
    {
        $state = $this->connectionState($ownerId);
        if (! $state['connected']) {
            return $this->evaluatePublish($state, $this->killSwitch->isPaused($ownerId));
        }
        $page = preg_match('/^linkedin:org:[1-9][0-9]{0,18}$/D', $destination);
        if ($page && config('linkedin.pages_enabled') === true
            && ! array_diff(['w_organization_social', 'rw_organization_admin'], $state['scopes'])) {
            return $this->evaluatePublish($state, $this->killSwitch->isPaused($ownerId), true);
        }
        if ($destination !== 'linkedin:personal' && $destination !== $this->personalDestination($ownerId)) {
            return ['allowed' => false, 'code' => 'page_permission', 'reason' => 'راجع صلاحية الصفحة والوجهة.'];
        }

        return $this->evaluatePublish($state, $this->killSwitch->isPaused($ownerId));
    }

    public function canReadAnalytics(int $ownerId): array
    {
        return $this->evaluateAnalytics($this->connectionState($ownerId), $this->killSwitch->isPaused($ownerId));
    }

    /**
     * Internal server-only credentials lookup; never pass this array to views or logs.
     */
    public function credentialsForAuthorizedCall(int $ownerId): ?array
    {
        $row = DB::table('linkedin_connections')->where('user_id', $ownerId)
            ->first(['identity', 'access_token', 'expires_at', 'granted_scopes']);

        if (! $row || ! is_string($row->access_token) || ! is_string($row->identity) || (int) $row->expires_at <= now()->timestamp) {
            return null;
        }

        try {
            $token = Crypt::decryptString($row->access_token);
            $identity = Crypt::decrypt($row->identity);
        } catch (DecryptException) {
            return null;
        }

        $sub = is_array($identity) && is_string($identity['sub'] ?? null) ? trim($identity['sub']) : '';
        if ($sub === '' || $token === '') {
            return null;
        }

        return [
            'token' => $token,
            'cipher' => $row->access_token,
            'author_urn' => "urn:li:person:{$sub}",
            'name' => is_string($identity['name'] ?? null) ? $identity['name'] : null,
            'scopes' => $this->decodeScopes($row->granted_scopes),
        ];
    }

    private function connectionState(int $ownerId): array
    {
        $row = DB::table('linkedin_connections')->where('user_id', $ownerId)
            ->first(['identity', 'access_token', 'expires_at', 'granted_scopes']);

        $hasIdentity = $row !== null && is_string($row->identity) && is_string($row->access_token);
        $expired = $hasIdentity && (int) $row->expires_at <= now()->timestamp;
        $readable = $hasIdentity && ! $expired && $this->credentialsForAuthorizedCall($ownerId) !== null;

        return [
            'configured' => $this->oauth->configured(),
            'connected' => $readable,
            'expired' => $expired,
            'scopes' => $row ? $this->decodeScopes($row->granted_scopes) : [],
        ];
    }

    private function evaluatePublish(array $state, bool $paused, bool $page = false): array
    {
        if ($paused) {
            return ['allowed' => false, 'status' => 'blocked', 'code' => 'kill_switch', 'reason' => GlobalKillSwitch::PAUSED_MESSAGE];
        }
        if (config('linkedin.publish_enabled') !== true) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'publish_disabled', 'reason' => 'النشر الرسمي معطّل على الخادم حاليًا. استخدم النسخ اليدوي أو وضع المحاكاة.'];
        }
        if (! $state['configured']) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'not_configured', 'reason' => 'يلزم إعداد تطبيق LinkedIn على الخادم أولًا.'];
        }
        if ($state['expired']) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'token_expired', 'reason' => 'انتهت صلاحية رمز LinkedIn. جدّد الربط أو استخدم النسخ اليدوي.'];
        }
        if (! $state['connected']) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'disconnected', 'reason' => 'حساب LinkedIn غير مرتبط. استخدم النسخ اليدوي أو اربط الحساب أولًا.'];
        }
        if (! $page && ! in_array('w_member_social', $state['scopes'], true)) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'permission_missing', 'reason' => 'الربط الحالي للهوية فقط ولا يحمل صلاحية النشر w_member_social. استخدم النسخ اليدوي للنص المعتمد.'];
        }

        return ['allowed' => true, 'status' => 'supported', 'code' => 'ok', 'reason' => 'متاح للنشر النصي بعد اعتماد النسخة المحددة (يتطلب موافقة لكل منشور).'];
    }

    private function evaluateAnalytics(array $state, bool $paused): array
    {
        if ($paused) {
            return ['allowed' => false, 'status' => 'blocked', 'code' => 'kill_switch', 'reason' => GlobalKillSwitch::PAUSED_MESSAGE];
        }
        if (config('linkedin.analytics_enabled') !== true) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'analytics_disabled', 'reason' => 'قراءة التحليلات معطّلة على الخادم وتتطلب موافقة Community Management API وصلاحية r_member_postAnalytics.'];
        }
        if (! $state['configured']) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'not_configured', 'reason' => 'راجع إعداد التطبيق.'];
        }
        if ($state['expired']) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'token_expired', 'reason' => 'انتهت صلاحية رمز LinkedIn؛ جدّد الربط لقراءة الإحصاءات.'];
        }
        if (! $state['connected']) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'disconnected', 'reason' => 'يلزم ربط حساب LinkedIn بصلاحية r_member_postAnalytics لقراءة التحليلات.'];
        }
        if (! in_array('r_member_postAnalytics', $state['scopes'], true)) {
            return ['allowed' => false, 'status' => 'needs_permission', 'code' => 'permission_missing', 'reason' => 'صلاحية r_member_postAnalytics غير ممنوحة؛ تُعرض البيانات غير المتاحة بوضوح دون أرقام وهمية.'];
        }

        return ['allowed' => true, 'status' => 'supported', 'code' => 'ok', 'reason' => 'متاح لقراءة إحصاءات منشوراتك المصرح بها فقط.'];
    }

    private function decodeScopes(?string $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter($decoded, fn ($s): bool => is_string($s) && preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $s) === 1)));
    }
}
