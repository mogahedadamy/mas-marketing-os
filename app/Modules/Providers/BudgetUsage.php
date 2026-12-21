<?php

namespace App\Modules\Providers;

use App\Models\ProviderMonthlyUsage;

final class BudgetUsage
{
    public function month(): string
    {
        return now('UTC')->format('Y-m');
    }

    public function view(int $ownerId, ProviderPolicy $policy): array
    {
        $month = $this->month();
        $totals = ProviderMonthlyUsage::query()->where('user_id', $ownerId)->where('month', $month)->first();
        $attempts = (int) $totals?->attempts;
        $reserved = (int) $totals?->reserved_cents;

        return [
            'month' => $month, 'attempts' => $attempts, 'reserved_cents' => $reserved,
            'remaining_attempts' => max(0, $policy->requestLimit - $attempts),
            'remaining_cents' => max(0, $policy->budgetCents - $reserved),
        ];
    }
}
