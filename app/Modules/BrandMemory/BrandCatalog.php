<?php

namespace App\Modules\BrandMemory;

use App\Models\Brand;
use App\Models\User;
use App\Modules\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Manages multiple brands under the single human owner (D-014). */
final class BrandCatalog
{
    public const MAX_BRANDS = 20;

    public const DEFAULT_EDITORIAL_MIX = [
        'engineering' => 35,
        'entrepreneurship' => 25,
        'product_journey' => 20,
        'ai' => 15,
        'design' => 5,
    ];

    public function __construct(
        private readonly BrandFields $fields,
        private readonly AuditLogService $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function list(User $owner): array
    {
        return Brand::query()
            ->where('user_id', $owner->id)
            ->withCount('platformAccounts')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (Brand $brand): array => [
                'id' => $brand->id,
                'slug' => $brand->slug,
                'name' => $brand->name,
                'tagline' => $brand->tagline,
                'is_default' => $brand->is_default,
                ...$this->fields->normalize($brand->profile_data ?? []),
                'editorial_mix' => $brand->editorial_mix ?? self::DEFAULT_EDITORIAL_MIX,
                'share_with_ai' => $brand->share_with_ai,
                'revision' => $brand->revision,
                'accounts_count' => (int) $brand->platform_accounts_count,
                'updated_at' => $brand->updated_at?->utc()->toISOString(),
            ])->all();
    }

    public function create(User $owner, #[\SensitiveParameter] array $input): Brand
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => 'اسم العلامة مطلوب ولا يتجاوز 120 حرفًا.']);
        }
        $validated = $this->fields->validate([
            ...$input,
            'revision' => 0,
            'share_with_ai' => (bool) ($input['share_with_ai'] ?? false),
        ]);
        $mix = $this->validateEditorialMix($input['editorial_mix'] ?? null);
        $tagline = isset($input['tagline']) && trim((string) $input['tagline']) !== ''
            ? mb_substr(trim((string) $input['tagline']), 0, 200)
            : null;

        return DB::transaction(function () use ($owner, $name, $input, $tagline, $validated, $mix): Brand {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            if (Brand::query()->where('user_id', $owner->id)->count() >= self::MAX_BRANDS) {
                throw ValidationException::withMessages(['name' => 'وصلت للحد الأقصى للعلامات الشخصية (20 علامة).']);
            }
            $slug = $this->uniqueSlug($owner->id, (string) ($input['slug'] ?? $name));
            $brand = Brand::query()->create([
                'user_id' => $owner->id,
                'slug' => $slug,
                'name' => $name,
                'tagline' => $tagline,
                'is_default' => (bool) ($input['is_default'] ?? false),
                'profile_data' => $validated['profile_data'],
                'editorial_mix' => $mix,
                'share_with_ai' => $validated['share_with_ai'],
                'revision' => 1,
                'consent_revision' => 1,
            ]);

            $this->audit->record($owner->id, 'brand.created', 'completed', "تم إنشاء العلامة ({$brand->name}).", 'brand', $brand->id, ['slug' => $slug]);

            return $brand;
        }, 3);
    }

    public function update(User $owner, int $brandId, #[\SensitiveParameter] array $input): Brand
    {
        $validated = $this->fields->validate($input);
        $mix = array_key_exists('editorial_mix', $input) ? $this->validateEditorialMix($input['editorial_mix']) : null;

        return DB::transaction(function () use ($owner, $brandId, $input, $validated, $mix): Brand {
            $brand = Brand::query()->where('user_id', $owner->id)->lockForUpdate()->findOrFail($brandId);
            if ($brand->revision !== $validated['revision']) {
                throw ValidationException::withMessages(['revision' => 'تغيّرت بيانات العلامة. حدّث الصفحة ثم أعد الحفظ.']);
            }
            $name = isset($input['name']) && trim((string) $input['name']) !== ''
                ? mb_substr(trim((string) $input['name']), 0, 120)
                : $brand->name;
            $tagline = array_key_exists('tagline', $input)
                ? (trim((string) $input['tagline']) !== '' ? mb_substr(trim((string) $input['tagline']), 0, 200) : null)
                : $brand->tagline;
            $changedConsent = $brand->share_with_ai !== $validated['share_with_ai'];

            $brand->fill([
                'name' => $name,
                'tagline' => $tagline,
                'profile_data' => $validated['profile_data'],
                'editorial_mix' => $mix ?? $brand->editorial_mix ?? self::DEFAULT_EDITORIAL_MIX,
                'share_with_ai' => $validated['share_with_ai'],
                'revision' => $brand->revision + 1,
                'consent_revision' => $brand->consent_revision + (int) $changedConsent,
            ])->save();

            $this->audit->record($owner->id, 'brand.updated', 'completed', "تم تحديث العلامة ({$brand->name}).", 'brand', $brand->id);

            return $brand;
        }, 3);
    }

    public function delete(User $owner, int $brandId): void
    {
        $brand = Brand::query()->where('user_id', $owner->id)->findOrFail($brandId);
        $name = $brand->name;
        $brand->delete();
        $this->audit->record($owner->id, 'brand.deleted', 'completed', "تم حذف العلامة ({$name}).", 'brand', $brandId);
    }

    /** @return array<string, int> */
    private function validateEditorialMix(mixed $input): array
    {
        if (! is_array($input)) {
            return self::DEFAULT_EDITORIAL_MIX;
        }
        $keys = array_keys(self::DEFAULT_EDITORIAL_MIX);
        $mix = [];
        $total = 0;
        foreach ($keys as $key) {
            $value = isset($input[$key]) ? (int) $input[$key] : 0;
            if ($value < 0 || $value > 100) {
                throw ValidationException::withMessages(['editorial_mix' => 'نسب المزيج التحريري يجب أن تكون بين 0 و100.']);
            }
            $mix[$key] = $value;
            $total += $value;
        }
        if ($total > 100) {
            throw ValidationException::withMessages(['editorial_mix' => 'مجموع نسب المزيج التحريري يجب ألا يتجاوز 100%.']);
        }

        return $mix;
    }

    private function uniqueSlug(int $ownerId, string $source): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'brand-'.substr(md5($source), 0, 8);
        }
        $base = mb_substr($base, 0, 56);
        $slug = $base;
        $suffix = 2;
        while (Brand::query()->where('user_id', $ownerId)->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
