<?php

namespace App\Modules\Safety;

use App\Models\SafetyControl;
use App\Modules\Audit\AuditLogService;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class GlobalKillSwitch
{
    public const PAUSED_MESSAGE = 'تم إيقاف العمليات الخارجية عبر مفتاح الإيقاف العام. القراءة المحلية وإلغاء الجدولة وحذف الربط المحلي ما زالت متاحة.';

    public function __construct(private readonly AuditLogService $audit) {}

    public function isPaused(int $ownerId): bool
    {
        return (bool) SafetyControl::query()
            ->whereKey($ownerId)
            ->value('external_operations_paused');
    }

    public function timezone(int $ownerId): string
    {
        $tz = SafetyControl::query()->whereKey($ownerId)->value('timezone');

        return is_string($tz) && in_array($tz, DateTimeZone::listIdentifiers(), true) ? $tz : 'UTC';
    }

    public function view(int $ownerId): array
    {
        $control = SafetyControl::query()->find($ownerId);

        return [
            'paused' => (bool) ($control?->external_operations_paused ?? false),
            'reason' => $control?->paused_reason,
            'paused_at' => $control?->paused_at?->utc()->toISOString(),
            'resumed_at' => $control?->resumed_at?->utc()->toISOString(),
            'timezone' => $this->timezone($ownerId),
            'scope' => 'يوقف جميع طلبات الذكاء الاصطناعي الحية وعمليات النشر والتحليلات الخارجية والجدولة المعلقة، ولا يسترد طلبًا خرج بالفعل، ولا يطلق المتراكم تلقائيًا عند الاستئناف.',
        ];
    }

    public function pause(int $ownerId, ?string $reason = null): void
    {
        $cleanReason = $this->cleanReason($reason);

        DB::transaction(function () use ($ownerId, $cleanReason): void {
            $now = now();
            SafetyControl::query()->updateOrCreate(
                ['user_id' => $ownerId],
                [
                    'external_operations_paused' => true,
                    'paused_reason' => $cleanReason,
                    'paused_at' => $now,
                ],
            );

            $heldPublications = 0;
            if (Schema::hasTable('publications')) {
                $heldPublications = DB::table('publications')
                    ->where('user_id', $ownerId)
                    ->where('execution_mode', 'linkedin_api')
                    ->whereIn('status', ['scheduled', 'queued'])
                    ->update([
                        'status' => 'paused',
                        'failure_code' => 'kill_switch',
                        'error_message' => 'أُوقف التنفيذ بسبب تفعيل مفتاح الإيقاف العام. أعد الجدولة يدويًا بعد الاستئناف.',
                        'updated_at' => $now,
                    ]);
            }

            $this->audit->record(
                $ownerId,
                'kill_switch.enabled',
                'blocked',
                'تم تفعيل مفتاح الإيقاف العام للعمليات الخارجية.',
                'safety',
                $ownerId,
                ['reason' => $cleanReason, 'held_publications' => $heldPublications],
            );
        }, 3);
    }

    public function resume(int $ownerId): void
    {
        DB::transaction(function () use ($ownerId): void {
            SafetyControl::query()->updateOrCreate(
                ['user_id' => $ownerId],
                [
                    'external_operations_paused' => false,
                    'paused_reason' => null,
                    'resumed_at' => now(),
                ],
            );

            // Intentionally never auto-dispatches paused/missed external items on resume.
            $this->audit->record(
                $ownerId,
                'kill_switch.disabled',
                'allowed',
                'تم استئناف العمليات الخارجية. المهام الموقوفة أو الفائتة لا تُرسل تلقائيًا وتحتاج مراجعة وإعادة جدولة.',
                'safety',
                $ownerId,
            );
        }, 3);
    }

    public function updateTimezone(int $ownerId, string $timezone): string
    {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['timezone' => 'المنطقة الزمنية غير صالحة.']);
        }

        SafetyControl::query()->updateOrCreate(
            ['user_id' => $ownerId],
            ['timezone' => $timezone],
        );

        $this->audit->record(
            $ownerId,
            'safety.timezone_updated',
            'completed',
            'تم تحديث المنطقة الزمنية المعتمدة للعرض والجدولة.',
            'safety',
            $ownerId,
            ['timezone' => $timezone],
        );

        return $timezone;
    }

    private function cleanReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }
        $trimmed = trim((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $reason));

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 240);
    }
}
