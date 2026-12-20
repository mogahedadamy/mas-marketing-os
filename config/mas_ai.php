<?php

return [
    // Enabling external text generation is an explicit operator decision.
    'driver' => env('MAS_AI_DRIVER', 'mock'),
    'provider' => env('MAS_AI_PROVIDER'),
    'model' => env('MAS_AI_MODEL'),
    'openai_key' => env('MAS_AI_OPENAI_KEY'),
];
