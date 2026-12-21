<?php

namespace App\Modules\BrandMemory;

use App\Models\BrandProfile;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\AI\AiFailure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class BrandMemory
{
    public function __construct(private readonly BrandFields $fields) {}

    public function view(User $owner): array
    {
        $profile = $this->owned($owner->id);

        return [
            ...$this->fields->normalize($profile?->profile_data ?? []),
            'share_with_ai' => $profile?->share_with_ai ?? false,
            'revision' => $profile?->revision ?? 0,
            'updated_at' => $profile?->updated_at?->toISOString(),
        ];
    }

    public function save(User $owner, #[\SensitiveParameter] array $input): void
    {
        $data = $this->fields->validate($input);

        DB::transaction(function () use ($owner, $data): void {
            // Serialize initial creation and revision checks for the owner.
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $profile = BrandProfile::query()->where('user_id', $owner->id)->lockForUpdate()->first();
            if (($profile?->revision ?? 0) !== $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'تغيّرت ذاكرة العلامة. حدّث الصفحة ثم أعد الحفظ.']);
            }
            if ($profile === null) {
                $profile = new BrandProfile;
                $profile->user_id = $owner->id;
            }
            $changedConsent = $profile->exists && $profile->share_with_ai !== $data['share_with_ai'];
            $profile->fill([
                'profile_data' => $data['profile_data'],
                'share_with_ai' => $data['share_with_ai'],
                'revision' => $data['revision'] + 1,
                'consent_revision' => ($profile->consent_revision ?? 1) + (int) $changedConsent,
            ])->save();
        }, 3);
    }

    /** Capture in the submission transaction; never resolve newer text for a pending run. */
    public function snapshot(int $ownerId, string $mode, ?int $expectedRevision = null, ?int $brandId = null): ?array
    {
        $profile = $brandId !== null
            ? \App\Models\Brand::query()->where('user_id', $ownerId)->findOrFail($brandId)
            : $this->owned($ownerId);
        $revision = $profile?->revision ?? 0;
        if (($expectedRevision !== null && $expectedRevision !== $revision && $brandId === null)
            || ($mode === 'ai' && $brandId === null && $profile?->share_with_ai === true && $expectedRevision !== $revision)) {
            throw ValidationException::withMessages(['content' => 'تغيّرت ذاكرة العلامة أو موافقة المشاركة. حدّث الصفحة قبل الإرسال.']);
        }
        if ($profile === null || ! $this->fields->hasContent($profile->profile_data)) {
            return null;
        }

        $snapshot = [
            'owner_id' => $ownerId,
            'revision' => $profile->revision,
            'consent_revision' => $profile->consent_revision,
            'share_with_ai' => $profile->share_with_ai,
            'profile_data' => $this->fields->normalize($profile->profile_data),
        ];
        if ($brandId !== null) {
            $snapshot['brand_id'] = $profile->id;
        }

        return $snapshot;
    }

    public function forAi(PipelineRun $run): ?string
    {
        try {
            $snapshot = $this->verifiedSnapshot($run);
            if ($snapshot === null || $snapshot['share_with_ai'] !== true) {
                return null;
            }
            $profile = isset($snapshot['brand_id'])
                ? \App\Models\Brand::query()->where('user_id', $snapshot['owner_id'])->find($snapshot['brand_id'])
                : $this->owned($snapshot['owner_id']);
            if ($profile === null || ! $profile->share_with_ai
                || $profile->consent_revision !== $snapshot['consent_revision']) {
                // Revocation is fail-closed, not a silent context change.
                throw new AiFailure(AiFailure::CONFIGURATION);
            }

            return $this->fields->prompt($snapshot['profile_data']);
        } catch (Throwable) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }
    }

    /** Re-check just before a provider call, outside the claim transaction. */
    public function assertCanShare(int $runId): void
    {
        $run = PipelineRun::query()->find($runId);
        if ($run === null) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }
        $this->forAi($run);
    }

    public function forMock(PipelineRun $run): array
    {
        return $this->verifiedSnapshot($run)['profile_data'] ?? [];
    }

    private function verifiedSnapshot(PipelineRun $run): ?array
    {
        $snapshot = $run->brand_snapshot;
        if ($snapshot === null) {
            return null;
        }
        if (! is_array($snapshot) || ($snapshot['owner_id'] ?? null) !== (int) $run->conversation->user_id
            || ! is_int($snapshot['consent_revision'] ?? null) || ! is_bool($snapshot['share_with_ai'] ?? null)
            || ! is_array($snapshot['profile_data'] ?? null)
            || $this->fields->normalize($snapshot['profile_data']) !== $snapshot['profile_data']) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }

        return $snapshot;
    }

    private function owned(int $ownerId): ?BrandProfile
    {
        return BrandProfile::query()->where('user_id', $ownerId)->first();
    }
}
