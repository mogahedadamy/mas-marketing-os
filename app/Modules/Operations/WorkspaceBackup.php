<?php

namespace App\Modules\Operations;

use App\Modules\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Portable, DB-engine-agnostic workspace backup & restore (works on MySQL 8.4 and SQLite).
 * Preserves already-encrypted columns as ciphertext (never decrypts secrets into backup files).
 */
final class WorkspaceBackup
{
    public const SCHEMA_VERSION = 1;

    /**
     * Ordered parent-before-child so foreign keys restore cleanly on MySQL and SQLite.
     */
    private const TABLES = [
        'users',
        'safety_controls',
        'brand_profiles',
        'brands',
        'platform_accounts',
        'provider_settings',
        'ai_provider_connections',
        'agent_model_routes',
        'provider_monthly_usage',
        'linkedin_connections',
        'linkedin_media',
        'conversations',
        'conversation_notes',
        'messages',
        'campaign_assignments',
        'pipeline_runs',
        'provider_attempts',
        'tasks',
        'drafts',
        'creative_briefs',
        'draft_versions',
        'mock_publications',
        'publications',
        'post_analytics_snapshots',
        'audit_logs',
        'community_items',
    ];

    public function __construct(private readonly AuditLogService $audit) {}

    public function exportToFile(string $path): array
    {
        $tables = [];
        $rowCounts = [];

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all();
            $tables[$table] = $rows;
            $rowCounts[$table] = count($rows);
        }

        $payload = [
            'schema_version' => self::SCHEMA_VERSION,
            'app' => 'mas-marketing-os',
            'db_driver' => (string) config('database.default'),
            'created_at_utc' => now()->utc()->toISOString(),
            'tables' => $tables,
        ];

        $checksum = $this->checksum($payload['tables']);
        $archive = [
            'meta' => [
                'schema_version' => $payload['schema_version'],
                'app' => $payload['app'],
                'db_driver' => $payload['db_driver'],
                'created_at_utc' => $payload['created_at_utc'],
                'checksum_sha256' => $checksum,
                'note' => 'Encrypted fields remain ciphertext. Keep APP_KEY safely backed up separately.',
            ],
            'tables' => $payload['tables'],
        ];

        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $json = json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $json) === false) {
            throw new RuntimeException("Unable to write backup file: {$path}");
        }
        @chmod($path, 0600);

        $ownerId = DB::table('users')->value('id');
        if ($ownerId !== null && Schema::hasTable('audit_logs')) {
            $this->audit->record(
                (int) $ownerId,
                'operations.backup_exported',
                'completed',
                'تم تصدير نسخة احتياطية مشفّرة الحقول للنظام بنجاح.',
                'operations',
                (int) $ownerId,
                ['tables' => count($tables), 'total_rows' => array_sum($rowCounts)],
            );
        }

        return ['path' => $path, 'checksum' => $checksum, 'counts' => $rowCounts];
    }

    public function restoreFromFile(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Backup file is missing or unreadable: {$path}");
        }

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || ! is_array($decoded['meta'] ?? null) || ! is_array($decoded['tables'] ?? null)) {
            throw new RuntimeException('Invalid backup archive structure.');
        }

        if (($decoded['meta']['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            throw new RuntimeException('Unsupported backup schema version.');
        }

        $expectedChecksum = (string) ($decoded['meta']['checksum_sha256'] ?? '');
        if ($expectedChecksum === '' || ! hash_equals($expectedChecksum, $this->checksum($decoded['tables']))) {
            throw new RuntimeException('Backup integrity checksum verification failed.');
        }

        $users = $decoded['tables']['users'] ?? [];
        if (! is_array($users) || count($users) > 1) {
            throw new RuntimeException('Refusing restore: single-owner invariant (D-014) allows at most one user account.');
        }

        $restoredCounts = [];

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($decoded, &$restoredCounts): void {
                foreach (array_reverse(self::TABLES) as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }

                foreach (self::TABLES as $table) {
                    if (! Schema::hasTable($table)) {
                        continue;
                    }
                    $rows = $decoded['tables'][$table] ?? [];
                    if (! is_array($rows) || $rows === []) {
                        $restoredCounts[$table] = 0;

                        continue;
                    }

                    foreach (array_chunk($rows, 100) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                    $restoredCounts[$table] = count($rows);
                }
            }, 3);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $ownerId = DB::table('users')->value('id');
        if ($ownerId !== null && Schema::hasTable('audit_logs')) {
            $this->audit->record(
                (int) $ownerId,
                'operations.backup_restored',
                'completed',
                'تمت استعادة النسخة الاحتياطية والتحقق من سلامتها بنجاح.',
                'operations',
                (int) $ownerId,
                ['total_rows' => array_sum($restoredCounts)],
            );
        }

        return ['counts' => $restoredCounts, 'checksum' => $expectedChecksum];
    }

    private function checksum(array $tables): string
    {
        return hash('sha256', json_encode($tables, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
