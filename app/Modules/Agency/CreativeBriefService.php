<?php

namespace App\Modules\Agency;

use App\Models\CreativeBrief;
use App\Models\Draft;
use App\Modules\Audit\AuditLogService;
use Illuminate\Validation\ValidationException;

final class CreativeBriefService
{
    public const FORMATS = ['single_visual', 'carousel', 'quote_card', 'code_snippet'];

    public function __construct(private readonly AuditLogService $audit) {}

    public function generateForDraft(int $draftId, int $ownerId, string $format = 'single_visual'): CreativeBrief
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw ValidationException::withMessages(['format' => 'صيغة الموجز البصري غير مدعومة.']);
        }

        $draft = Draft::query()
            ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
            ->findOrFail($draftId);

        $headline = $this->extractHeadline($draft->content);
        $slides = $format === 'carousel' ? $this->buildSlides($draft->content, $headline) : null;
        $direction = $this->visualDirection($format, $headline);
        $altText = $this->altText($format, $headline);
        $prompt = $this->imagePrompt($format);

        $brief = CreativeBrief::query()->updateOrCreate(
            ['draft_id' => $draft->id],
            [
                'user_id' => $ownerId,
                'format' => $format,
                'headline' => $headline,
                'visual_direction' => $direction,
                'slides' => $slides,
                'alt_text' => $altText,
                'image_prompt' => $prompt,
                'source' => 'local',
            ],
        );

        $this->audit->record(
            $ownerId,
            'creative_brief.generated',
            'completed',
            "تم إنشاء موجز بصري ({$format}) للمسودة #{$draft->id}.",
            'draft',
            $draft->id,
            ['format' => $format, 'brief_id' => $brief->id],
        );

        return $brief;
    }

    /** @return array{id: int, format: string, headline: string, visual_direction: string, slides: list<array{index: int, title: string, body: string}>|null, alt_text: string, image_prompt: string|null, source: string, updated_at: string|null} */
    public static function formatView(CreativeBrief $brief): array
    {
        return [
            'id' => $brief->id,
            'format' => $brief->format,
            'headline' => $brief->headline,
            'visual_direction' => $brief->visual_direction,
            'slides' => $brief->slides,
            'alt_text' => $brief->alt_text,
            'image_prompt' => $brief->image_prompt,
            'source' => $brief->source,
            'updated_at' => $brief->updated_at?->utc()->toISOString(),
        ];
    }

    private function extractHeadline(string $content): string
    {
        $lines = preg_split('/\R+/u', trim($content), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = trim((string) ($lines[0] ?? 'منشور مهني جديد'));
        $sentence = preg_split('/[.!؟?]/u', $first, 2)[0] ?? $first;
        $clean = trim($sentence) !== '' ? trim($sentence) : $first;

        return mb_substr($clean, 0, 140);
    }

    private function visualDirection(string $format, string $headline): string
    {
        return match ($format) {
            'carousel' => "سلسلة من 4 شرائح بنسبة 4:5، خلفية فاتحة (#f8faf9) وعناوين بخط IBM Plex Sans Arabic مع إبراز بلون #0f766e. الشريحة الأولى تبرز العنوان: «{$headline}».",
            'quote_card' => "بطاقة اقتباس نظيفة بنسبة 1:1 بهامش مريح 64px، تباين عالٍ بين النص (#0f172a) والخلفية، وإبراز الفكرة الأساسية: «{$headline}».",
            'code_snippet' => "بطاقة تقنية داكنة (#0f172a) تعرض مقتطفًا برمجيًا مختصرًا أو رسمًا معماريًا مبسطًا مع عنوان واضح أعلى البطاقة: «{$headline}».",
            default => "تصميم ثابت واحد بنسبة 1.91:1 أو 4:5 يجمع بين عنوان مباشر («{$headline}») وعنصر بصري هندسي بسيط خالٍ من الازدحام.",
        };
    }

    /** @return list<array{index: int, title: string, body: string}> */
    private function buildSlides(string $content, string $headline): array
    {
        $paragraphs = preg_split('/\R+/u', trim($content), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $second = mb_substr(trim((string) ($paragraphs[1] ?? 'المشكلة العملية والسياق الحقيقي.')), 0, 180);
        $third = mb_substr(trim((string) ($paragraphs[2] ?? 'الخطوات العملية والقرارات التقنية المتخذة.')), 0, 180);
        $fourth = mb_substr(trim((string) ($paragraphs[3] ?? 'الدرس الأساسي وسؤال للنقاش المهني.')), 0, 180);

        return [
            ['index' => 1, 'title' => 'الغلاف', 'body' => $headline],
            ['index' => 2, 'title' => 'السياق / المشكلة', 'body' => $second],
            ['index' => 3, 'title' => 'الحل / الخطوات', 'body' => $third],
            ['index' => 4, 'title' => 'الخلاصة', 'body' => $fourth],
        ];
    }

    private function altText(string $format, string $headline): string
    {
        $label = match ($format) {
            'carousel' => 'شرائح تعليمية',
            'quote_card' => 'بطاقة اقتباس',
            'code_snippet' => 'بطاقة تقنية',
            default => 'تصميم منشور',
        };

        return mb_substr("{$label} يلخص فكرة: {$headline}", 0, 500);
    }

    private function imagePrompt(string $format): string
    {
        return match ($format) {
            'carousel' => 'Minimal editorial slide cover, clean geometric teal and slate accents, generous negative space, crisp flat vector aesthetic, no text baked in.',
            'quote_card' => 'Minimal modern abstract light background with subtle architectural grid and deep teal accent line, soft lighting, no text.',
            'code_snippet' => 'Clean dark slate developer studio backdrop with subtle teal glowing geometric lines representing modular system architecture, no text.',
            default => 'Modern minimalist editorial illustration in deep teal (#0f766e) and soft off-white (#f8faf9), representing structured product engineering and clarity, no text.',
        };
    }
}
