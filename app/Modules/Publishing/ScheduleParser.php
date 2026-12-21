<?php

namespace App\Modules\Publishing;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ScheduleParser
{
    public function validateTimezone(string $timezone): string
    {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['schedule_timezone' => 'المنطقة الزمنية المحددة غير صالحة.']);
        }

        return $timezone;
    }

    /**
     * Parses a local datetime string in the owner's timezone and returns UTC.
     */
    public function parseFutureUtc(?string $localDateTime, string $timezone): ?CarbonImmutable
    {
        $tz = $this->validateTimezone($timezone);
        if ($localDateTime === null || trim($localDateTime) === '') {
            return null;
        }

        $input = trim($localDateTime);
        try {
            // Support ISO-8601 (with or without seconds) and HTML datetime-local (YYYY-MM-DDTHH:MM).
            if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $input) === 1) {
                $format = strlen($input) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';
                $normalized = str_replace(' ', 'T', $input);
                $parsed = CarbonImmutable::createFromFormat($format, $normalized, new DateTimeZone($tz));
                if ($parsed === false || $parsed->format($format) !== $normalized) {
                    throw new \RuntimeException('Invalid date');
                }
            } else {
                $parsed = CarbonImmutable::parse($input, new DateTimeZone($tz));
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['scheduled_for' => 'صيغة موعد النشر غير صالحة.']);
        }

        $utc = $parsed->utc();
        if ($utc->lessThanOrEqualTo(now()->utc())) {
            throw ValidationException::withMessages(['scheduled_for' => 'يجب أن يكون موعد الجدولة في المستقبل.']);
        }
        if ($utc->greaterThan(now()->utc()->addYear())) {
            throw ValidationException::withMessages(['scheduled_for' => 'الجدولة متاحة حتى سنة واحدة قادمة كحد أقصى.']);
        }

        return $utc;
    }
}
