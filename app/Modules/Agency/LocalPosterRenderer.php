<?php

namespace App\Modules\Agency;

/** Renders clean, XML-escaped SVG social media posters for mock/offline Graphic Design Studio mode. */
final class LocalPosterRenderer
{
    /** @var array<string, array{0: int, 1: int}> */
    public const DIMENSIONS = [
        '1080x1080' => [1080, 1080],
        '1080x1350' => [1080, 1350],
        '1200x627' => [1200, 627],
        '1080x1920' => [1080, 1920],
    ];

    /** @var array<string, string> */
    private const TYPE_LABELS = [
        'social_poster' => 'بوستر سوشيال ميديا',
        'carousel_cover' => 'غلاف كاروسيل',
        'quote_card' => 'بطاقة اقتباس',
        'infographic' => 'إنفوجرافيك',
        'product_launch' => 'إطلاق منتج',
    ];

    /** @param array{dimensions: string, design_type: string, language: string, headline: string, highlights?: list<string>, brand_label?: string} $spec */
    public function render(array $spec): string
    {
        [$w, $h] = self::DIMENSIONS[$spec['dimensions']] ?? [1080, 1080];
        $type = (string) ($spec['design_type'] ?? 'social_poster');
        $lang = (string) ($spec['language'] ?? 'ar');
        $isLight = $type === 'quote_card';
        $isRtl = $lang !== 'en';
        $pad = (int) round($w * 0.08);
        $anchor = $isRtl ? 'end' : 'start';
        $textX = $isRtl ? $w - $pad : $pad;
        $dir = $isRtl ? 'rtl' : 'ltr';

        $bgStart = $isLight ? '#f8faf9' : '#0b2427';
        $bgEnd = $isLight ? '#e6f4f1' : '#0f766e';
        $ink = $isLight ? '#0f172a' : '#f8fafc';
        $muted = $isLight ? '#475569' : '#cbd5e1';
        $accent = $isLight ? '#0f766e' : '#5eead4';
        $badgeBg = $isLight ? '#ccfbf1' : 'rgba(255,255,255,0.14)';
        $badgeText = $isLight ? '#0d5f59' : '#99f6e4';

        $badgeLabel = $this->esc($lang === 'en' ? strtoupper(str_replace('_', ' ', $type)) : (self::TYPE_LABELS[$type] ?? 'بوستر سوشيال ميديا'));
        $brand = $this->esc(mb_substr((string) ($spec['brand_label'] ?? 'MAS Marketing OS'), 0, 48));
        $dimText = $this->esc("{$w}×{$h}");

        $headlineSize = $h <= 700 ? 48 : ($w >= 1080 ? 60 : 50);
        $headlineLines = $this->wrapText((string) ($spec['headline'] ?? 'تصميم منشور جديد'), $h <= 700 ? 34 : 26, 3);
        $titleY = $h <= 700 ? (int) round($h * 0.36) : (int) round($h * 0.32);

        $titleSvg = '';
        foreach ($headlineLines as $idx => $line) {
            $ly = $titleY + ($idx * (int) round($headlineSize * 1.32));
            $titleSvg .= sprintf(
                '<text x="%d" y="%d" font-size="%d" font-weight="700" fill="%s" text-anchor="%s" direction="%s">%s</text>',
                $textX, $ly, $headlineSize, $ink, $anchor, $dir, $this->esc($line),
            );
        }

        $highlightsSvg = '';
        $highlights = array_slice($spec['highlights'] ?? [], 0, 3);
        $bodyStartY = $titleY + (count($headlineLines) * (int) round($headlineSize * 1.32)) + ($h <= 700 ? 28 : 48);
        $bodySize = $h <= 700 ? 24 : 30;
        foreach ($highlights as $i => $item) {
            $hy = $bodyStartY + ($i * (int) round($bodySize * 1.75));
            $bullet = $isRtl ? '◆ ' : '• ';
            $highlightsSvg .= sprintf(
                '<text x="%d" y="%d" font-size="%d" font-weight="500" fill="%s" text-anchor="%s" direction="%s">%s</text>',
                $textX, $hy, $bodySize, $muted, $anchor, $dir, $this->esc($bullet.mb_substr((string) $item, 0, 56)),
            );
        }

        $badgeW = $h <= 700 ? 260 : 290;
        $badgeX = $isRtl ? $w - $pad - $badgeW : $pad;
        $badgeY = $pad;
        $footerY = $h - $pad;

        return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$bgStart}"/>
      <stop offset="100%" stop-color="{$bgEnd}"/>
    </linearGradient>
  </defs>
  <rect width="{$w}" height="{$h}" fill="url(#bg)"/>
  <circle cx="{$pad}" cy="{$h}" r="{$w}" fill="none" stroke="{$accent}" stroke-opacity="0.12" stroke-width="2"/>
  <circle cx="{$w}" cy="0" r="{$h}" fill="none" stroke="{$accent}" stroke-opacity="0.1" stroke-width="2"/>
  <rect x="{$pad}" y="{$pad}" width="{$w}" height="{$h}" fill="none" stroke="{$accent}" stroke-opacity="0.0"/>
  <rect x="{$badgeX}" y="{$badgeY}" width="{$badgeW}" height="54" rx="27" fill="{$badgeBg}" stroke="{$accent}" stroke-opacity="0.3"/>
  <g font-family="IBM Plex Sans Arabic, Noto Sans Arabic, Segoe UI, Arial, sans-serif">
    <text x="{$badgeX}" y="{$badgeY}" dx="145" dy="35" font-size="22" font-weight="600" fill="{$badgeText}" text-anchor="middle">{$badgeLabel}</text>
    {$titleSvg}
    <line x1="{$pad}" y1="{$footerY}" x2="{$w}" y2="{$footerY}" stroke="{$accent}" stroke-opacity="0.28" stroke-width="2" transform="translate(0, -58)"/>
    {$highlightsSvg}
    <text x="{$textX}" y="{$footerY}" font-size="26" font-weight="700" fill="{$accent}" text-anchor="{$anchor}">{$brand}</text>
    <text x="{$badgeX}" y="{$footerY}" dx="60" font-size="20" font-weight="500" fill="{$muted}" text-anchor="middle">{$dimText}</text>
  </g>
</svg>
SVG;
    }

    /** @return list<string> */
    private function wrapText(string $text, int $maxChars, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : "{$current} {$word}";
            if (mb_strlen($candidate) <= $maxChars) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                $current = $word;
                if (count($lines) === $maxLines - 1) {
                    break;
                }
            }
        }
        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = mb_strlen($current) > $maxChars + 4 ? mb_substr($current, 0, $maxChars).'…' : $current;
        }

        return $lines !== [] ? $lines : ['تصميم منشور'];
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
