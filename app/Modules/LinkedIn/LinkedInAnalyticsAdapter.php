<?php

namespace App\Modules\LinkedIn;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Official LinkedIn Member Creator Post Analytics adapter.
 * Endpoint: GET https://api.linkedin.com/rest/memberCreatorPostAnalytics
 * Requires Community Management API approval and r_member_postAnalytics scope.
 * Unmeasured or unavailable metrics are returned as null, never fabricated as 0.
 */
final class LinkedInAnalyticsAdapter
{
    private const ENDPOINT = 'https://api.linkedin.com/rest/memberCreatorPostAnalytics';

    private const QUERY_MAP = [
        'impressions' => 'IMPRESSION',
        'members_reached' => 'MEMBERS_REACHED',
        'reactions' => 'REACTION',
        'comments' => 'COMMENT',
        'reshares' => 'RESHARE',
        'saves' => 'POST_SAVE',
    ];

    public function fetchPostMetrics(
        #[\SensitiveParameter] string $accessToken,
        string $postUrn,
    ): array {
        $version = (string) config('linkedin.api_version', '202611');
        $metrics = [
            'impressions' => null,
            'members_reached' => null,
            'reactions' => null,
            'comments' => null,
            'reshares' => null,
            'saves' => null,
        ];
        $anySucceeded = false;

        foreach (self::QUERY_MAP as $field => $queryType) {
            try {
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->withoutRedirecting()
                    ->connectTimeout(4)
                    ->timeout(10)
                    ->withHeaders([
                        'LinkedIn-Version' => $version,
                        'X-Restli-Protocol-Version' => '2.0.0',
                    ])
                    ->get(self::ENDPOINT, [
                        'q' => 'entity',
                        'entity' => $postUrn,
                        'queryType' => $queryType,
                        'aggregation' => 'TOTAL',
                    ]);

                if (! $response->ok()) {
                    if (in_array($response->status(), [401, 403], true)) {
                        return ['ok' => false, 'http_status' => $response->status(), 'metrics' => $metrics];
                    }

                    continue;
                }

                $count = $response->json('elements.0.count');
                if (is_int($count) && $count >= 0) {
                    $metrics[$field] = $count;
                    $anySucceeded = true;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return ['ok' => $anySucceeded, 'http_status' => $anySucceeded ? 200 : null, 'metrics' => $metrics];
    }
}
