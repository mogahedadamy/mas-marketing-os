<?php

namespace App\Modules\LinkedIn;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LinkedInConnection
{
    public function __construct(private readonly LinkedInOAuth $oauth) {}

    public function view(int $ownerId): array
    {
        $configured = $this->oauth->configured();
        $row = $this->row($ownerId)->whereNotNull('identity')->first(['identity', 'expires_at']);
        $name = null;
        if ($row) {
            try {
                $name = Crypt::decrypt($row->identity)['name'];
            } catch (DecryptException) {
                // Retain the disconnect option even if a key is unavailable.
                $configured = false;
            }
        }
        $expired = $row && (int) $row->expires_at <= now()->timestamp;

        return [
            'configured' => $configured, 'connected' => $row !== null && ! $expired,
            'expired' => $expired, 'name' => $name,
            'expires_at' => $row ? gmdate('c', (int) $row->expires_at) : null,
        ];
    }

    public function begin(int $ownerId, string $sessionId): string
    {
        if (! $this->oauth->configured() || ! User::whereKey($ownerId)->where('owner_slot', User::OWNER_SLOT)->exists()) {
            throw new RuntimeException('LinkedIn disabled.');
        }

        $state = bin2hex(random_bytes(32));
        DB::table('linkedin_connections')->upsert([[
            'user_id' => $ownerId, 'state_digest' => $this->digest($state, $sessionId),
            'state_until' => now()->timestamp + 600,
        ]], ['user_id'], ['state_digest', 'state_until']);

        return $this->oauth->authorize($state);
    }

    public function finish(int $ownerId, string $sessionId, #[\SensitiveParameter] array $query): bool
    {
        $state = $query['state'] ?? null;
        if (! $this->oauth->configured() || ! is_string($state) || ! preg_match('/^[a-f0-9]{64}$/D', $state)) {
            return false;
        }

        // Consume atomically before HTTP. A newer attempt or disconnect fences late responses.
        $claim = bin2hex(random_bytes(32));
        $claimed = $this->row($ownerId)->where('state_digest', $this->digest($state, $sessionId))
            ->where('state_until', '>', now()->timestamp)
            ->update(['state_digest' => $claim, 'state_until' => null]);
        $code = $query['code'] ?? null;
        if ($claimed !== 1 || isset($query['error']) || ! is_string($code) || ! preg_match('/^[!-~]{1,4096}$/D', $code)) {
            return false;
        }

        $data = $this->oauth->exchange($code);

        return $this->row($ownerId)->where('state_digest', $claim)->update([
            'state_digest' => null, 'identity' => Crypt::encrypt($data['identity']),
            'access_token' => Crypt::encryptString($data['token']), 'expires_at' => $data['expires_at'],
        ]) === 1;
    }

    public function disconnect(int $ownerId): void
    {
        $this->row($ownerId)->delete();
    }

    private function row(int $ownerId): \Illuminate\Database\Query\Builder
    {
        return DB::table('linkedin_connections')->where('user_id', $ownerId);
    }

    private function digest(string $state, string $sessionId): string
    {
        return hash('sha256', implode('|', [$state, $sessionId, config('linkedin.client_id'), config('linkedin.redirect_uri')]));
    }
}
