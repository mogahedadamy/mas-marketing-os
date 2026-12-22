<?php

return [
    'enabled' => env('MAS_LINKEDIN_ENABLED', false),
    'publish_enabled' => env('MAS_LINKEDIN_PUBLISH_ENABLED', false),
    'analytics_enabled' => env('MAS_LINKEDIN_ANALYTICS_ENABLED', false),
    'pages_enabled' => env('MAS_LINKEDIN_PAGES_ENABLED', false),
    'api_version' => env('MAS_LINKEDIN_API_VERSION', '202611'),
    'schedule_grace_minutes' => (int) env('MAS_SCHEDULE_GRACE_MINUTES', 15),
    'client_id' => env('MAS_LINKEDIN_CLIENT_ID'),
    'client_secret' => env('MAS_LINKEDIN_CLIENT_SECRET'),
    'redirect_uri' => env('MAS_LINKEDIN_REDIRECT_URI'),
];
