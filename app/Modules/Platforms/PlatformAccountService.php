<?php

namespace App\Modules\Platforms;

use App\Models\Brand;
use App\Models\PlatformAccount;
use App\Modules\Audit\AuditLogService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PlatformAccountService
{
    public function __construct(
        private readonly PlatformRegistry $registry,
        private readonly AuditLogService $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function list(int $ownerId): array
    {
        return PlatformAccount::query()
            ->where('user_id', $ownerId)
            ->with('brand:id,name,slug')
            ->orderBy('platform')
            ->orderBy('label')
            ->get()
            ->map(fn (PlatformAccount $account): array => [
                'id' => $account->id,
                'platform' => $account->platform,
                'account_key' => $account->account_key,
                'label' => $account->label,
                'handle' => $account->handle,
                'brand_id' => $account->brand_id,
                'brand_name' => $account->brand?->name,
                'is_active' => $account->is_active,
            ])->all();
    }

    public function create(int $ownerId, array $input): PlatformAccount
    {
        $platform = (string) ($input['platform'] ?? '');
        if (! $this->registry->isSupported($platform)) {
            throw ValidationException::withMessages(['platform' => 'المنصة المختارة غير مدعومة.']);
        }
        $label = trim((string) ($input['label'] ?? ''));
        if ($label === '' || mb_strlen($label) > 120) {
            throw ValidationException::withMessages(['label' => 'اسم الحساب مطلوب ولا يتجاوز 120 حرفًا.']);
        }
        $brandId = isset($input['brand_id']) && $input['brand_id'] !== '' ? (int) $input['brand_id'] : null;
        if ($brandId !== null) {
            Brand::query()->where('user_id', $ownerId)->findOrFail($brandId);
        }

        $handle = isset($input['handle']) && trim((string) $input['handle']) !== ''
            ? mb_substr(ltrim(trim((string) $input['handle']), '@'), 0, 120)
            : null;
        $baseSlug = Str::slug($handle ?: $label) ?: 'account';
        $accountKey = $this->uniqueKey($ownerId, $platform, $baseSlug);

        $account = PlatformAccount::query()->create([
            'user_id' => $ownerId,
            'brand_id' => $brandId,
            'platform' => $platform,
            'account_key' => $accountKey,
            'label' => $label,
            'handle' => $handle,
            'is_active' => true,
        ]);

        $this->audit->record(
            $ownerId,
            'platform.account_added',
            'completed',
            "تم تسجيل الحساب ({$label}) على منصة {$platform} (دون تخزين أسرار).",
            'platform_account',
            $account->id,
            ['platform' => $platform, 'account_key' => $accountKey],
        );

        return $account;
    }

    public function delete(int $ownerId, int $accountId): void
    {
        $account = PlatformAccount::query()->where('user_id', $ownerId)->findOrFail($accountId);
        $label = $account->label;
        $account->delete();

        $this->audit->record(
            $ownerId,
            'platform.account_removed',
            'completed',
            "تم حذف سجل الحساب ({$label}).",
            'platform_account',
            $accountId,
        );
    }

    private function uniqueKey(int $ownerId, string $platform, string $baseSlug): string
    {
        $slug = mb_substr($baseSlug, 0, 70);
        $candidate = "{$platform}:{$slug}";
        $suffix = 2;
        while (PlatformAccount::query()
            ->where('user_id', $ownerId)
            ->where('platform', $platform)
            ->where('account_key', $candidate)
            ->exists()) {
            $candidate = "{$platform}:{$slug}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }
}
