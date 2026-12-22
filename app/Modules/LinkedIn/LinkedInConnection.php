<?php

namespace App\Modules\LinkedIn;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LinkedInConnection
{
    public function __construct(
        private readonly \App\Modules\Safety\GlobalKillSwitch $stop,
        private readonly LinkedInOAuth $oauth,
        private readonly LinkedInCapabilities $capabilities,
        private readonly \App\Modules\Audit\AuditLogService $audit,
    ) {}

    public function view(int $ownerId): array
    {
        $configured = $this->oauth->configured();
        $row = $this->row($ownerId)->whereNotNull('identity')->first(['identity', 'expires_at', 'verified_at', 'health_reason']);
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
            'paused' => $this->stop->isPaused($ownerId),
            'verified_at' => $row?->verified_at,
            'health_reason' => $row?->health_reason,
            'options' => array_values(array_filter(['publish', 'analytics', 'pages'], fn ($p) => config("linkedin.{$p}_enabled") === true)),
            'configured' => $configured, 'connected' => $row !== null && ! $expired,
            'expired' => $expired, 'name' => $name,
            'expires_at' => $row ? gmdate('c', (int) $row->expires_at) : null,
            'capabilities' => $this->capabilities->matrix($ownerId),
        ];
    }

    public function begin(int $ownerId, string $sessionId, string $purpose = 'identity'): string
    {
        if (! $this->oauth->configured() || ! User::whereKey($ownerId)->where('owner_slot', User::OWNER_SLOT)->exists()) {
            throw new RuntimeException('LinkedIn disabled.');
        }

        $optional = [
            'publish' => ['w_member_social'],
            'analytics' => ['r_member_postAnalytics'],
            'pages' => ['w_organization_social', 'rw_organization_admin'],
        ];
        if ($this->stop->isPaused($ownerId) || ($purpose !== 'identity'
            && (! isset($optional[$purpose]) || config("linkedin.{$purpose}_enabled") !== true))) {
            throw new RuntimeException('Consent unavailable.');
        }
        $previous = $this->capabilities->matrix($ownerId)['granted_scopes'];
        $existing = array_intersect(array_merge(...array_values($optional)), $previous);
        $requested = implode(' ', array_unique(array_merge(['openid', 'profile'], $existing, $optional[$purpose] ?? [])));
        $state = bin2hex(random_bytes(32));
        DB::table('linkedin_connections')->upsert([[
            'user_id' => $ownerId, 'requested_scopes' => $requested,
            'state_digest' => $this->digest($state, $sessionId.$requested),
            'state_until' => now()->timestamp + 600,
        ]], ['user_id'], ['state_digest', 'state_until', 'requested_scopes']);

        return $this->oauth->authorize($state, $requested);
    }

    public function finish(int $ownerId, string $sessionId, #[\SensitiveParameter] array $query): bool
    {
        $state = $query['state'] ?? null;
        if (! $this->oauth->configured() || ! is_string($state) || ! preg_match('/^[a-f0-9]{64}$/D', $state)) {
            return false;
        }

        // Consume atomically before HTTP. A newer attempt or disconnect fences late responses.
        $claim = bin2hex(random_bytes(32));
        $prior = $this->row($ownerId)->first();
        $requested = $prior?->requested_scopes;
        if (! $requested || $this->stop->isPaused($ownerId)) {
            return false;
        }
        $claimed = $this->row($ownerId)->where('state_digest', $this->digest($state, $sessionId.$requested))
            ->where('state_until', '>', now()->timestamp)
            ->update(['state_digest' => $claim, 'state_until' => null]);
        $code = $query['code'] ?? null;
        if ($claimed !== 1 || isset($query['error']) || ! is_string($code) || ! preg_match('/^[!-~]{1,4096}$/D', $code)) {
            return false;
        }

        $active = fn () => ! $this->stop->isPaused($ownerId) && $this->row($ownerId)->where('state_digest', $claim)->exists();
        $data = $this->oauth->exchange($code, $active, $requested !== 'openid profile');
        $wanted = explode(' ', $requested);
        if (! $active() || array_diff($wanted, $data['scopes'])
            || ($prior->identity && Crypt::decrypt($prior->identity)['sub'] !== $data['identity']['sub'])) {
            return false;
        }
        $data['scopes'] = $wanted;

        $saved = $this->row($ownerId)->where('state_digest', $claim)->update([
            'state_digest' => null, 'requested_scopes' => null,
            'verified_at' => now(), 'health_reason' => 'oauth',
            'identity' => Crypt::encrypt($data['identity']),
            'granted_scopes' => json_encode($data['scopes'], JSON_THROW_ON_ERROR),
            'access_token' => Crypt::encryptString($data['token']),
            'expires_at' => $data['expires_at'],
        ]) === 1;

        if ($saved) {
            $this->audit->record(
                $ownerId,
                'linkedin.identity_connected',
                'completed',
                'تم التحقق من الهوية وحفظ الصلاحيات المطلوبة المثبتة.',
                'linkedin',
                $ownerId,
                ['scopes' => implode(' ', $data['scopes'])],
            );
        }

        return $saved;
    }

    public function disconnect(int $ownerId): void
    {
        $this->row($ownerId)->delete();
        $this->audit->record(
            $ownerId,
            'linkedin.disconnected',
            'completed',
            'تم حذف ربط LinkedIn المحلي.',
            'linkedin',
            $ownerId,
        );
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
