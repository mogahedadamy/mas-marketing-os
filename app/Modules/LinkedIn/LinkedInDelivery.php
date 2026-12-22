<?php

namespace App\Modules\LinkedIn;

use App\Models\Draft;
use App\Models\Publication;
use App\Modules\Approval\ApprovalFingerprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class LinkedInDelivery
{
    public function __construct(
        private LinkedInCapabilities $caps,
        private ApprovalFingerprint $fingerprint,
        private LinkedInPublisher $publisher,
        private MediaUpload $media,
    ) {}

    public function send(#[\SensitiveParameter] array $claim): LinkedInPublishResult
    {
        $owner = $claim['owner_id'];
        $page = str_starts_with($claim['target'], 'linkedin:org:');
        $author = $page ? 'urn:li:organization:'.substr($claim['target'], 13) : $claim['author_urn'];
        $deadline = microtime(true) + 50;
        $response = null;
        $request = function (string $method, string $path, mixed $body = null) use ($claim, $deadline, &$response) {
            $response = null;
            $this->guard($claim, $deadline);
            $client = Http::withoutRedirecting()->connectTimeout(4)->timeout(10);
            if ($method === 'put') {
                // Signed upload URL only. Never forward OAuth to a storage endpoint.
                throw_unless(preg_match('~^https://www\.linkedin\.com/dms-uploads/[^\s\\\\]+$~D', $path), RuntimeException::class);
                $response = $client->withBody($body, 'application/octet-stream')->put($path);
            } else {
                $client->withToken($claim['token'])->acceptJson()->withHeaders([
                    'LinkedIn-Version' => config('linkedin.api_version'), 'X-Restli-Protocol-Version' => '2.0.0',
                ]);
                $url = 'https://api.linkedin.com/rest/'.$path;
                $response = $method === 'get' ? $client->get($url) : $client->post($url, $body);
            }
            throw_unless($response->successful(), RuntimeException::class);

            return $response;
        };

        try {
            if ($page) {
                $this->verifyPage($author, $request);
            }
            $media = $claim['items'] ? $this->media->prepare($owner, $author, $claim['items'], $request) : null;
            if ($page && $media) {
                $this->verifyPage($author, $request);
            }
            $this->guard($claim, $deadline);
        } catch (Throwable) {
            $status = $response?->failed() ? $response->status() : null;
            $this->rejectCredentials($claim, $status);
            return new LinkedInPublishResult(
                $status === 429 ? LinkedInPublishResult::RATE_LIMITED : LinkedInPublishResult::FAILED,
                $status, failureCode: $status === 429 ? 'rate_limited' : 'preflight_failed',
                safeMessage: 'توقف قبل النشر. تحقق من الصلاحية والوجهة ومعالجة الوسائط وحالة الإيقاف.',
                retryAfterSeconds: $status === 429 ? $this->publisher->parseRetryAfter($response->header('Retry-After')) : null,
            );
        }

        $result = $this->publisher->publishText($claim['token'], $author, $claim['content'], $media);
        $this->rejectCredentials($claim, $result->httpStatus);

        return $result;
    }

    private function verifyPage(string $author, callable $request): void
    {
        $rows = $request('get', 'organizationAcls?q=roleAssignee&role=ADMINISTRATOR&state=APPROVED&count=100&start=0')->json('elements');
        foreach ($rows as $row) {
            if (($row['organization'] ?? null) === $author && ($row['role'] ?? null) === 'ADMINISTRATOR'
                && ($row['state'] ?? null) === 'APPROVED') {
                return;
            }
        }
        throw new RuntimeException('Page role unavailable.');
    }

    private function guard(array $claim, float $deadline): void
    {
        $owner = $claim['owner_id'];
        $draft = Draft::findOrFail($claim['draft_id']);
        $pub = Publication::findOrFail($claim['publication_id']);
        throw_unless(microtime(true) < $deadline && $pub->status === 'executing' && ! $pub->cancelled_at
            && $pub->claim_token === $claim['claim_token'] && $pub->claim_expires_at?->isFuture()
            && $draft->revision === $pub->revision && $draft->approval_hash === $pub->approval_hash
            && $draft->destination_account_key === $claim['target'] && $pub->destination_account_key === $claim['target']
            && $this->fingerprint->isValid($draft, $owner)
            && ($this->caps->credentialsForAuthorizedCall($owner)['token'] ?? null) === $claim['token']
            && $this->caps->canPublish($owner, $claim['target'])['allowed'], RuntimeException::class);
    }

    private function rejectCredentials(array $claim, ?int $status): void
    {
        if (in_array($status, [401, 403], true)) {
            DB::table('linkedin_connections')->where('user_id', $claim['owner_id'])
                ->where('access_token', $claim['cipher'])->update([
                    'health_reason' => 'http_'.$status, 'granted_scopes' => '[]',
                    'state_digest' => null, 'state_until' => null, 'requested_scopes' => null,
                    'expires_at' => now()->timestamp, 'verified_at' => null,
                ]);
        }
    }
}
