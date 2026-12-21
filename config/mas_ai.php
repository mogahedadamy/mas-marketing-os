<?php

return [
    // Enabling external text generation is an explicit operator decision.
    // Owner profiles additionally need their own enabled flag/key/model/budget.
    'driver' => env('MAS_AI_DRIVER', 'mock'),
    // Legacy server-side mode stays available only through explicit bounded opt-in.
    'legacy_enabled' => env('MAS_AI_LEGACY_ENABLED', false),
    'provider' => env('MAS_AI_PROVIDER'),
    'model' => env('MAS_AI_MODEL'),
    'openai_key' => env('MAS_AI_OPENAI_KEY'),
    'legacy_monthly_request_limit' => env('MAS_AI_LEGACY_MONTHLY_REQUEST_LIMIT', 0),
    'legacy_monthly_budget_cents' => env('MAS_AI_LEGACY_MONTHLY_BUDGET_CENTS', 0),
    'legacy_per_request_cents' => env('MAS_AI_LEGACY_PER_REQUEST_CENTS', 0),
];
