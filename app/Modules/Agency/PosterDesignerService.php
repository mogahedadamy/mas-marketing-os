<?php

namespace App\Modules\Agency;

use App\Models\Draft;
use App\Modules\AI\ImageGenerationGateway;
use App\Modules\Audit\AuditLogService;
use App\Modules\Providers\RoleModelRouter;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Coordinates the Graphic Design Team brief, marketing copy, and poster asset generation. */
final class PosterDesignerService
{
    public const DESIGN_TYPES = ['social_poster', 'carousel_cover', 'quote_card', 'infographic', 'product_launch'];
    public const LANGUAGES = ['ar', 'en', 'bilingual'];

    public function __construct(
        private readonly CreativeBriefService $briefs,
        private readonly LocalPosterRenderer $localRenderer,
        private readonly ImageGenerationGateway $imageGateway,
        private readonly RoleModelRouter $router,
        private readonly GlobalKillSwitch $killSwitch,
        private readonly AuditLogService $audit,
    ) {}

    public function designForDraft(int $draftId, int $ownerId, array $input): Draft
    {
        $dimensions = (string) ($input['dimensions'] ?? '1080x1080');
        $designType = (string) ($input['design_type'] ?? 'social_poster');
        $language = (string) ($input['language'] ?? 'ar');
        $notes = trim((string) ($input['design_notes'] ?? ''));

        if (! array_key_exists($dimensions, LocalPosterRenderer::DIMENSIONS)) {
            throw ValidationException::withMessages(['dimensions' => 'مقاس التصميم غير مدعوم.']);
        }
        if (! in_array($designType, self::DESIGN_TYPES, true)) {
            throw ValidationException::withMessages(['design_type' => 'نوع التصميم غير مدعوم.']);
        }
        if (! in_array($language, self::LANGUAGES, true)) {
            throw ValidationException::withMessages(['language' => 'لغة التصميم غير مدعومة.']);
        }

        $draft = Draft::query()
            ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
            ->with('run.conversation.brand')
            ->findOrFail($draftId);

        $briefFormat = $designType === 'carousel_cover' ? 'carousel' : ($designType === 'quote_card' ? 'quote_card' : 'single_visual');
        $brief = $this->briefs->generateForDraft($draft->id, $ownerId, $briefFormat);

        $copy = MarketingCopyFormatter::extract($draft->content, $draft->destination_platform ?: 'linkedin');
        $caption = $draft->caption ?: $copy['caption'];
        $hashtags = ! empty($draft->hashtags) ? $draft->hashtags : $copy['hashtags'];

        $dir = storage_path('app/posters');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $liveTarget = (config('mas_ai.driver') === 'ai' && ! $this->killSwitch->isPaused($ownerId))
            ? $this->router->resolveForRole($ownerId, 'poster_designer')
            : null;

        if ($liveTarget !== null) {
            $prompt = trim($brief->image_prompt.' Design type: '.$designType.', aspect: '.$dimensions.', language: '.$language.'. '.$notes);
            $image = $this->imageGateway->generate($liveTarget, mb_substr($prompt, 0, 1500), $dimensions);
            $filename = 'draft_'.$draft->id.'_'.Str::random(12).'.'.$image['ext'];
            file_put_contents($dir.'/'.$filename, $image['bytes']);
            $mime = $image['mime'];
            $source = 'ai_image';
            $model = $liveTarget->model;
        } else {
            $lines = preg_split('/\R+/u', trim($draft->content), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $highlights = array_slice(array_filter(array_map('trim', array_slice($lines, 1))), 0, 3);
            $svg = $this->localRenderer->render([
                'dimensions' => $dimensions,
                'design_type' => $designType,
                'language' => $language,
                'headline' => $brief->headline,
                'highlights' => array_values($highlights),
                'brand_label' => $draft->run?->conversation?->brand?->name ?? 'MAS Marketing OS',
            ]);
            $filename = 'draft_'.$draft->id.'_'.Str::random(12).'.svg';
            file_put_contents($dir.'/'.$filename, $svg);
            $mime = 'image/svg+xml';
            $source = 'mock_svg';
            $model = 'local-graphic-studio';
        }

        $updates = [
            'caption' => $caption,
            'hashtags' => $hashtags,
            'poster_path' => $filename,
            'poster_mime' => $mime,
            'poster_dimensions' => $dimensions,
            'poster_design_type' => $designType,
            'poster_language' => $language,
            'poster_source' => $source,
            'poster_model' => $model,
        ];

        // Any visual change to an already-approved draft resets approval so the owner reviews the final post.
        if ($draft->status === 'approved') {
            $updates += [
                'revision' => $draft->revision + 1,
                'status' => 'pending',
                'approval_hash' => null,
                'approved_revision' => null,
                'approved_by' => null,
                'approved_at' => null,
            ];
        }

        $draft->update($updates);

        $this->audit->record(
            $ownerId,
            'draft.poster_designed',
            'completed',
            "تم إنتاج بوستر ({$designType} · {$dimensions} · {$source}) للمسودة #{$draft->id}.",
            'draft',
            $draft->id,
            ['dimensions' => $dimensions, 'design_type' => $designType, 'language' => $language, 'source' => $source, 'model' => $model],
        );

        return $draft->fresh();
    }
}
