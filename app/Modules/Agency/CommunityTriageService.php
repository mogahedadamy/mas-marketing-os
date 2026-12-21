<?php

namespace App\Modules\Agency;

use App\Models\CommunityItem;
use App\Modules\Audit\AuditLogService;
use Illuminate\Validation\ValidationException;

/** Manual-intake community triage with encrypted storage and human-approved replies (zero scraping or auto-send). */
final class CommunityTriageService
{
    public const SENSITIVE_WARNING = '⚠️ تعليق حساس: يلزم مراجعة بشرية متأنية قبل أي رد يدوي.';

    public function __construct(private readonly AuditLogService $audit) {}

    public function create(int $ownerId, array $input): CommunityItem
    {
        $platform = (string) ($input['platform'] ?? 'linkedin');
        if (! in_array($platform, ['linkedin', 'x', 'instagram', 'facebook'], true)) {
            throw ValidationException::withMessages(['platform' => 'المنصة غير مدعومة.']);
        }
        $comment = trim((string) ($input['comment_text'] ?? ''));
        if ($comment === '' || mb_strlen($comment) > 2000) {
            throw ValidationException::withMessages(['comment_text' => 'نص التعليق مطلوب ولا يتجاوز 2000 حرف.']);
        }

        $classification = $this->classify($comment);
        $priority = $this->priority($classification);
        $reply = $this->suggestReply($classification);

        $item = CommunityItem::query()->create([
            'user_id' => $ownerId,
            'platform' => $platform,
            'brand_slug' => isset($input['brand_slug']) && trim((string) $input['brand_slug']) !== ''
                ? mb_substr(trim((string) $input['brand_slug']), 0, 64)
                : null,
            'author_label' => mb_substr(trim((string) ($input['author_label'] ?? 'معلّق')) ?: 'معلّق', 0, 120),
            'comment_text' => $comment,
            'classification' => $classification,
            'priority' => $priority,
            'suggested_reply' => $reply,
            'status' => 'pending',
        ]);

        $this->audit->record(
            $ownerId,
            'community.item_logged',
            'completed',
            "تم تسجيل تعليق وتصنيفه ({$classification} / {$priority}) يدويًا للمراجعة.",
            'community_item',
            $item->id,
            ['platform' => $platform, 'classification' => $classification, 'priority' => $priority],
        );

        return $item;
    }

    public function updateReply(int $itemId, int $ownerId, string $reply): CommunityItem
    {
        $clean = trim($reply);
        if ($clean === '' || mb_strlen($clean) > 2000) {
            throw ValidationException::withMessages(['suggested_reply' => 'نص الرد المقترح مطلوب ولا يتجاوز 2000 حرف.']);
        }
        $item = $this->owned($itemId, $ownerId);
        $item->update(['suggested_reply' => $clean, 'status' => 'pending', 'approved_at' => null]);

        return $item;
    }

    public function approve(int $itemId, int $ownerId): CommunityItem
    {
        $item = $this->owned($itemId, $ownerId);
        $item->update(['status' => 'approved', 'approved_at' => now()]);
        $this->audit->record($ownerId, 'community.reply_approved', 'allowed', "تم اعتماد الرد المقترح للتعليق #{$item->id}.", 'community_item', $item->id);

        return $item;
    }

    public function markCopied(int $itemId, int $ownerId): CommunityItem
    {
        $item = $this->owned($itemId, $ownerId);
        if (! in_array($item->status, ['approved', 'copied'], true)) {
            throw ValidationException::withMessages(['status' => 'يجب اعتماد الرد بشريًا قبل نسخه للإرسال اليدوي.']);
        }
        $item->update(['status' => 'copied', 'copied_at' => now()]);
        $this->audit->record($ownerId, 'community.reply_copied', 'completed', "تم نسخ الرد المعتمد يدويًا للتعليق #{$item->id} (دون إرسال آلي).", 'community_item', $item->id);

        return $item;
    }

    public function dismiss(int $itemId, int $ownerId): CommunityItem
    {
        $item = $this->owned($itemId, $ownerId);
        $item->update(['status' => 'dismissed']);
        $this->audit->record($ownerId, 'community.item_dismissed', 'completed', "تم إغلاق/تجاهل التعليق #{$item->id}.", 'community_item', $item->id);

        return $item;
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $ownerId, int $limit = 15): array
    {
        return CommunityItem::query()
            ->where('user_id', $ownerId)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (CommunityItem $item): array => [
                'id' => $item->id,
                'platform' => $item->platform,
                'brand_slug' => $item->brand_slug,
                'author_label' => $item->author_label,
                'comment_text' => $item->comment_text,
                'classification' => $item->classification,
                'priority' => $item->priority,
                'suggested_reply' => $item->suggested_reply,
                'status' => $item->status,
                'approved_at' => $item->approved_at?->utc()->toISOString(),
                'copied_at' => $item->copied_at?->utc()->toISOString(),
                'created_at' => $item->created_at?->utc()->toISOString(),
            ])->all();
    }

    private function owned(int $itemId, int $ownerId): CommunityItem
    {
        return CommunityItem::query()->where('user_id', $ownerId)->findOrFail($itemId);
    }

    private function classify(string $text): string
    {
        if (preg_match('/(شكو[ىي]|احتيال|قانون|حظر|هجوم|سياس|مخالف|scam|fraud|legal|lawsuit|complaint|ban)/iu', $text) === 1) {
            return 'sensitive';
        }
        if (substr_count(strtolower($text), 'http') >= 2 || preg_match('/(اربح\s+ال[آا]ن|كسب\s+سريع|promo\s+spam|free\s+crypto)/iu', $text) === 1) {
            return 'spam';
        }
        if (preg_match('/(سعر|تكلف|عرض\s+توضيح|تواصل|شراك|تجرب[ةه]|اشتراك|demo|price|pricing|partner|buy)/iu', $text) === 1) {
            return 'lead';
        }
        if (preg_match('/(كود|برمج|معماري|كيف|خط[أا]|مشكلة|api|laravel|react|mysql|error|bug)/iu', $text) === 1) {
            return 'technical_question';
        }

        return 'feedback';
    }

    private function priority(string $classification): string
    {
        return match ($classification) {
            'lead', 'sensitive' => 'high',
            'spam' => 'low',
            default => 'normal',
        };
    }

    private function suggestReply(string $classification): string
    {
        return match ($classification) {
            'sensitive' => self::SENSITIVE_WARNING.' شكرًا لملاحظتك، سأراجع النقطة بعناية وأتواصل معك بشكل مباشر لتوضيح الأمر بدقة.',
            'lead' => 'أهلًا بك وشكرًا لاهتمامك. يسعدني مشاركة التفاصيل المناسبة لاحتياجك وترتيب تواصل مباشر في الوقت الذي يناسبك.',
            'technical_question' => 'سؤال ممتاز. خلاصة التجربة أننا نختار الأبسط والأكثر قابلية للصيانة أولًا، وإذا أردت شاركني السياق وسأفصّل الخيار الأنسب.',
            'spam' => 'لا يُنصح بالرد على هذا التعليق.',
            default => 'شكرًا لك على المشاركة والتفاعل، يسعدني سماع رأيك وخبرتك حول هذه النقطة.',
        };
    }
}
