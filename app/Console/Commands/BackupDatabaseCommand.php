<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'app:backup-database
        {--verify : Verify the gzip archive integrity and SHA-256 checksum immediately after creation}
        {--prune=14 : Delete backup archives older than N days (0 to disable pruning)}
        {--restore-check= : Verify an existing backup archive path can be decompressed and matches its SHA-256 manifest}';

    protected $description = 'Create a compressed, checksum-verified database backup (MySQL or SQLite) with automated retention pruning.';

    public function handle(): int
    {
        $backupDir = storage_path('app/backups');
        File::ensureDirectoryExists($backupDir, 0750, true);

        if ($restorePath = (string) $this->option('restore-check')) {
            return $this->verifyArchive($restorePath) ? self::SUCCESS : self::FAILURE;
        }

        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver", 'mysql');
        $timestamp = now('Asia/Dubai')->format('Y-m-d_His');
        $archivePath = $backupDir.DIRECTORY_SEPARATOR."db-backup-{$driver}-{$timestamp}.sql.gz";

        try {
            $sqlPayload = $driver === 'sqlite'
                ? $this->dumpViaPdo($connection)
                : ($this->tryMysqldump($connection) ?? $this->dumpViaPdo($connection));

            $gz = gzencode($sqlPayload, 6);
            if ($gz === false) {
                throw new \RuntimeException('Failed to gzip-compress backup payload.');
            }

            File::put($archivePath, $gz);
            @chmod($archivePath, 0640);

            $sha256 = hash_file('sha256', $archivePath);
            $manifest = [
                'file' => basename($archivePath),
                'driver' => $driver,
                'connection' => $connection,
                'size_bytes' => filesize($archivePath),
                'sha256' => $sha256,
                'created_at' => now()->toIso8601String(),
            ];
            File::put($archivePath.'.sha256.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            if ($this->option('verify') && ! $this->verifyArchive($archivePath)) {
                $this->error("Backup verification failed for {$archivePath}");

                return self::FAILURE;
            }

            $pruneDays = max(0, (int) $this->option('prune'));
            $pruned = 0;
            if ($pruneDays > 0) {
                $cutoff = now()->subDays($pruneDays)->getTimestamp();
                foreach (File::files($backupDir) as $file) {
                    if ($file->getMTime() < $cutoff && str_starts_with($file->getFilename(), 'db-backup-')) {
                        File::delete($file->getPathname());
                        $pruned++;
                    }
                }
            }

            $this->info(sprintf(
                'Database backup created: %s (%.1f KB, sha256:%s, pruned:%d)',
                basename($archivePath),
                filesize($archivePath) / 1024,
                substr((string) $sha256, 0, 12),
                $pruned
            ));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('BackupDatabaseCommand failed', ['error' => $e->getMessage()]);
            $this->error('Database backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    protected function verifyArchive(string $archivePath): bool
    {
        if (! is_file($archivePath)) {
            $this->error("Archive not found: {$archivePath}");

            return false;
        }

        $raw = @file_get_contents($archivePath);
        if ($raw === false || $raw === '') {
            return false;
        }

        $decoded = @gzdecode($raw);
        if ($decoded === false || ! str_contains($decoded, '-- Dunes Discovery Database Backup')) {
            return false;
        }

        $manifestPath = $archivePath.'.sha256.json';
        if (is_file($manifestPath)) {
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            $expected = is_array($manifest) ? ($manifest['sha256'] ?? null) : null;
            if (is_string($expected) && ! hash_equals($expected, (string) hash_file('sha256', $archivePath))) {
                $this->error('SHA-256 checksum mismatch.');

                return false;
            }
        }

        $this->info('Backup archive verified cleanly: '.basename($archivePath));

        return true;
    }

    protected function tryMysqldump(string $connection): ?string
    {
        $cfg = config("database.connections.{$connection}", []);
        if (empty($cfg['database']) || empty($cfg['username'])) {
            return null;
        }

        $args = [
            'mysqldump',
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--host='.(string) ($cfg['host'] ?? '127.0.0.1'),
            '--port='.(string) ($cfg['port'] ?? 3306),
            '--user='.(string) $cfg['username'],
            (string) $cfg['database'],
        ];

        try {
            $process = new Process($args, null, [
                'MYSQL_PWD' => (string) ($cfg['password'] ?? ''),
            ]);
            $process->setTimeout(180);
            $process->run();

            if ($process->isSuccessful() && trim($process->getOutput()) !== '') {
                return "-- Dunes Discovery Database Backup (mysqldump)\n-- Generated: ".now()->toIso8601String()."\n\n".$process->getOutput();
            }
        } catch (\Throwable) {
            // Fall back to portable PDO SQL dump
        }

        return null;
    }

    protected function dumpViaPdo(string $connection): string
    {
        $pdo = DB::connection($connection)->getPdo();
        $driver = (string) config("database.connections.{$connection}.driver", 'sqlite');
        $lines = [
            '-- Dunes Discovery Database Backup (portable PDO dump)',
            '-- Driver: '.$driver,
            '-- Generated: '.now()->toIso8601String(),
            '',
        ];

        $tables = [];
        if ($driver === 'sqlite') {
            $rows = DB::connection($connection)->select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            foreach ($rows as $r) {
                $tables[] = (string) $r->name;
            }
        } else {
            foreach (Schema::connection($connection)->getTableListing() as $t) {
                $tables[] = (string) $t;
            }
        }

        foreach ($tables as $table) {
            // Skip ephemeral cache/session/log tables from portable fallback to keep archive lean
            if (in_array($table, ['cache', 'cache_locks', 'sessions', 'request_logs'], true)) {
                continue;
            }
            $lines[] = "-- Table: {$table}";
            $rows = DB::connection($connection)->table($table)->get();
            foreach ($rows as $row) {
                $arr = (array) $row;
                if ($arr === []) {
                    continue;
                }
                $cols = implode(', ', array_map(static fn ($c) => '`'.str_replace('`', '``', (string) $c).'`', array_keys($arr)));
                $vals = implode(', ', array_map(static function ($v) use ($pdo) {
                    if ($v === null) {
                        return 'NULL';
                    }
                    if (is_bool($v)) {
                        return $v ? '1' : '0';
                    }

                    return $pdo->quote((string) $v);
                }, array_values($arr)));
                $lines[] = "INSERT INTO `{$table}` ({$cols}) VALUES ({$vals});";
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }
}
