<?php

namespace App\Modules\Agency;

/** Extracts clean marketing caption and grounded hashtags from a draft without fabricating facts. */
final class MarketingCopyFormatter
{
    /** @var array<string, string> */
    private const TOPIC_HASHTAGS = [
        'برمج|كود|هندس|laravel|react|php|typescript|api|code|software' => '#هندسة_البرمجيات',
        'رياد|مؤسس|شرك|ناشئ|founder|startup|business' => '#ريادة_الأعمال',
        'منتج|إطلاق|ميزة|تطبيق|product|launch|saas' => '#تطوير_المنتجات',
        'ذكاء\s*اصطناع|مودل|وكيل|وكلاء|ai|llm|agent' => '#الذكاء_الاصطناعي',
        'تسويق|محتو|جمهور|حمل|marketing|content|brand' => '#التسويق_الرقمي',
        'تصميم|واجه|تجرب|ui|ux|design' => '#تصميم_المنتجات',
        'لينكد|linkedin' => '#LinkedIn',
        'متاجر|محاسب|حساباتي|retail|accounting' => '#إدارة_الأعمال',
    ];

    /** @return array{caption: string, hashtags: list<string>} */
    public static function extract(string $content, string $platform = 'linkedin'): array
    {
        $clean = trim($content);
        $lines = preg_split('/\R+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $caption = self::buildCaption($lines, $platform);

        preg_match_all('/#[\p{L}\p{N}_]{2,40}/u', $clean, $matches);
        $tags = [];
        foreach ($matches[0] ?? [] as $found) {
            if (! in_array($found, $tags, true)) {
                $tags[] = $found;
            }
        }

        if (count($tags) < 3) {
            foreach (self::TOPIC_HASHTAGS as $pattern => $tag) {
                if (preg_match('/('.$pattern.')/iu', $clean) === 1 && ! in_array($tag, $tags, true)) {
                    $tags[] = $tag;
                }
                if (count($tags) >= 5) {
                    break;
                }
            }
        }

        if ($tags === []) {
            $tags = ['#التسويق_الرقمي', '#ريادة_الأعمال', '#تطوير_المنتجات'];
        }

        return [
            'caption' => $caption,
            'hashtags' => array_slice($tags, 0, 6),
        ];
    }

    /** @param list<string> $lines */
    private static function buildCaption(array $lines, string $platform): string
    {
        $max = match ($platform) {
            'x' => 240,
            'instagram' => 1800,
            default => 2200,
        };
        $body = trim(implode("\n\n", array_slice($lines, 0, 4)));

        return mb_strlen($body) > $max ? mb_substr($body, 0, $max - 1).'…' : $body;
    }

    /** @return list<string> */
    public static function parseHashtagsInput(mixed $raw): array
    {
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw)) {
            $items = preg_split('/[\s,،]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } else {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            $tag = trim((string) $item);
            $tag = ltrim($tag, '#');
            $tag = preg_replace('/[^\p{L}\p{N}_]/u', '', $tag) ?? '';
            if ($tag === '' || mb_strlen($tag) < 2) {
                continue;
            }
            $formatted = '#'.mb_substr($tag, 0, 40);
            if (! in_array($formatted, $clean, true)) {
                $clean[] = $formatted;
            }
            if (count($clean) >= 12) {
                break;
            }
        }

        return $clean;
    }
}
