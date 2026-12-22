<?php

namespace App\Modules\LinkedIn;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class LinkedInOAuth
{
    public function configured(): bool
    {
        $uri = config('linkedin.redirect_uri');

        return config('linkedin.enabled') === true && ! config('app.debug')
            && filled(config('app.key'))
            && is_string(config('linkedin.client_id')) && filled(config('linkedin.client_id'))
            && is_string(config('linkedin.client_secret')) && filled(config('linkedin.client_secret'))
            && is_string($uri) && filter_var($uri, FILTER_VALIDATE_URL)
            && parse_url($uri, PHP_URL_SCHEME) === 'https'
            && parse_url($uri, PHP_URL_PATH) === '/linkedin/callback'
            && parse_url($uri, PHP_URL_USER) === null
            && $uri === rtrim(config('app.url'), '/').'/linkedin/callback';
    }

    public function authorize(string $state, string $scopes): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
            'response_type' => 'code', 'client_id' => config('linkedin.client_id'),
            'redirect_uri' => config('linkedin.redirect_uri'), 'scope' => $scopes, 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Use the access token only with the fixed userinfo endpoint. No app login or ID token parsing. */
    public function exchange(#[\SensitiveParameter] string $code, callable $active, bool $verifyOptional): array
    {
        $issued = now()->timestamp;
        $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(10)
            ->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'authorization_code', 'code' => $code,
                'redirect_uri' => config('linkedin.redirect_uri'),
                'client_id' => config('linkedin.client_id'), 'client_secret' => config('linkedin.client_secret'),
            ]);
        $token = $response->json('access_token');
        $ttl = $response->json('expires_in');
        $rawScope = $response->json('scope');
        if (! $response->ok() || ! is_string($token) || ! preg_match('/^[!-~]{1,8192}$/D', $token)
            || ! is_int($ttl) || $ttl < 1 || $ttl > 31536000) {
            throw new RuntimeException('Invalid LinkedIn token response.');
        }

        if ($verifyOptional && ! filled($rawScope) && $active()) {
            $inspection = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(8)
                ->post('https://www.linkedin.com/oauth/v2/introspectToken', [
                    'client_id' => config('linkedin.client_id'), 'client_secret' => config('linkedin.client_secret'),
                    'token' => $token,
                ]);
            if (! $inspection->ok() || $inspection->json('active') !== true
                || $inspection->json('client_id', config('linkedin.client_id')) !== config('linkedin.client_id')) {
                throw new RuntimeException('Invalid token status.');
            }
            $rawScope = $inspection->json('scope');
        }
        $scopes = is_string($rawScope)
            ? array_values(array_unique(array_filter(
                preg_split('/[\s,]+/', trim($rawScope)) ?: [],
                fn (string $s): bool => preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $s) === 1,
            )))
            : ['openid', 'profile'];

        if (! $active()) {
            throw new RuntimeException('Consent interrupted.');
        }
        $profile = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(10)
            ->get('https://api.linkedin.com/v2/userinfo');
        $sub = $profile->json('sub');
        $name = $profile->json('name');
        if (! $profile->ok() || ! is_string($sub) || trim($sub) === '' || strlen($sub) > 512
            || $issued + $ttl <= now()->timestamp) {
            throw new RuntimeException('Invalid LinkedIn identity.');
        }
        if (! is_string($name) || mb_strlen($name) > 200 || preg_match('/[\p{Cc}\p{Cf}]/u', $name)
            || str_contains($name, $token) || str_contains($name, $code) || str_contains($name, config('linkedin.client_secret'))) {
            $name = null;
        }

        return [
            'token' => $token,
            'expires_at' => $issued + $ttl,
            'identity' => compact('sub', 'name'),
            'scopes' => $scopes,
        ];
    }
}
