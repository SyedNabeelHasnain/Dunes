<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'app:backup-database
        {--verify : Verify the gzip archive integrity and SHA-256 checksum immediately after creation}
        {--prune=14 : Delete backup archives older than N days (0 to disable pruning)}
        {--release : Require a verified native MySQL or MariaDB backup with schema and data}
        {--restore-check= : Verify an existing backup archive path can be decompressed and matches its SHA-256 manifest}';

    protected $description = 'Create a compressed, checksum-verified database backup (MySQL or SQLite) with automated retention pruning.';

    public function handle(): int
    {
        $backupDir = storage_path('app/backups');
        File::ensureDirectoryExists($backupDir, 0750, true);
        $release = (bool) $this->option('release');

        if ($restorePath = (string) $this->option('restore-check')) {
            return $this->verifyArchive($restorePath, $release) ? self::SUCCESS : self::FAILURE;
        }

        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver", 'mysql');
        $timestamp = now('Asia/Dubai')->format('Y-m-d_His');
        if ($release) {
            $timestamp .= '-'.Str::random(8);
        }
        $archivePath = $backupDir.DIRECTORY_SEPARATOR."db-backup-{$driver}-{$timestamp}.sql.gz";

        try {
            $nativeMetadata = [];
            if ($release) {
                if (! in_array($driver, ['mysql', 'mariadb'], true)) {
                    throw new RuntimeException('Release backups require a MySQL or MariaDB connection.');
                }
                $nativeMetadata = $this->createNativeReleaseArchive($connection, $archivePath);
            } else {
                $sqlPayload = $driver === 'sqlite'
                    ? $this->dumpViaPdo($connection)
                    : ($this->tryMysqldump($connection) ?? $this->dumpViaPdo($connection));
                $gz = gzencode($sqlPayload, 6);
                if ($gz === false || File::put($archivePath, $gz) !== strlen($gz)) {
                    throw new RuntimeException('Failed to create the gzip backup archive.');
                }
            }

            @chmod($archivePath, 0640);

            $sha256 = hash_file('sha256', $archivePath);
            $manifest = [
                'file' => basename($archivePath),
                'driver' => $driver,
                'connection' => $connection,
                'size_bytes' => filesize($archivePath),
                'sha256' => $sha256,
                'created_at' => now()->toIso8601String(),
            ] + $nativeMetadata;
            $encodedManifest = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (File::put($archivePath.'.sha256.json', $encodedManifest) !== strlen($encodedManifest)) {
                throw new RuntimeException('Failed to write the backup checksum manifest.');
            }
            @chmod($archivePath.'.sha256.json', 0640);

            if (($release || $this->option('verify')) && ! $this->verifyArchive($archivePath, $release)) {
                throw new RuntimeException('Backup verification failed.');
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
            if ($release) {
                File::delete([$archivePath, $archivePath.'.sha256.json']);
            }
            Log::error('BackupDatabaseCommand failed', ['error' => $e->getMessage()]);
            $this->error('Database backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    protected function verifyArchive(string $archivePath, bool $release = false): bool
    {
        if (! is_file($archivePath)) {
            $this->error("Archive not found: {$archivePath}");

            return false;
        }

        $manifestPath = $archivePath.'.sha256.json';
        $manifest = is_file($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : null;
        $expected = $manifest['sha256'] ?? null;
        if (($release || is_file($manifestPath)) && (! is_string($expected) || ! preg_match('/\A[a-f0-9]{64}\z/', $expected)
            || ! hash_equals($expected, (string) hash_file('sha256', $archivePath)))) {
            $this->error('Backup checksum manifest is missing, invalid or mismatched.');

            return false;
        }

        if ($release) {
            if (($manifest['format'] ?? null) !== 'native-sql'
                || ! in_array($manifest['driver'] ?? null, ['mysql', 'mariadb'], true)
                || ($manifest['size_bytes'] ?? null) !== filesize($archivePath)
                || ! $this->verifyReleaseSql($archivePath, $manifest['tables'] ?? null)) {
                $this->error('Backup does not contain a verified native SQL schema and completion footer.');

                return false;
            }
        } else {
            $decoded = @gzdecode((string) @file_get_contents($archivePath));
            if ($decoded === false || ! str_contains($decoded, '-- Dunes Discovery Database Backup')) {
                return false;
            }
        }

        $this->info('Backup archive verified cleanly: '.basename($archivePath));

        return true;
    }

    private function createNativeReleaseArchive(string $connection, string $archivePath): array
    {
        $database = DB::connection($connection);
        $cfg = $database->getConfig();
        if (empty($cfg['database']) || empty($cfg['username'])) {
            throw new RuntimeException('Release backup database name and user must be configured.');
        }

        $tables = $database->getSchemaBuilder()->getTables($cfg['database']);
        if ($tables === [] || collect($tables)->contains(fn (array $table) => strcasecmp($table['engine'] ?? '', 'InnoDB') !== 0)) {
            throw new RuntimeException('Release backup requires a nonempty database with transactional InnoDB tables.');
        }

        $sqlPath = tempnam(dirname($archivePath), '.release-sql-');
        if ($sqlPath === false) {
            throw new RuntimeException('Could not create private temporary storage for the native dump.');
        }

        try {
            $client = $this->dumpNativeSql($cfg, $this->nativeConnectionOptions($database, $cfg), $sqlPath);
            $this->compressNativeSql($sqlPath, $archivePath);

            return ['format' => 'native-sql', 'client' => $client, 'tables' => array_column($tables, 'name')];
        } finally {
            File::delete($sqlPath);
        }
    }

    private function nativeConnectionOptions(Connection $database, #[\SensitiveParameter] array $cfg): array
    {
        $socket = (string) ($cfg['unix_socket'] ?? '');

        // An explicit port may send the client over TCP even when PDO uses its default socket.
        if ($socket !== '' || stripos((string) $database->getPdo()->getAttribute(PDO::ATTR_CONNECTION_STATUS), 'via unix socket') !== false) {
            $socket = $socket !== '' ? $socket : (string) ini_get('pdo_mysql.default_socket');

            return $socket !== '' ? ['--protocol=SOCKET', '--socket='.$socket] : ['--protocol=SOCKET'];
        }

        return ['--protocol=TCP', '--host='.($cfg['host'] ?? '127.0.0.1'), '--port='.($cfg['port'] ?? 3306)];
    }

    private function dumpNativeSql(#[\SensitiveParameter] array $cfg, array $connectionOptions, string $sqlPath): string
    {
        foreach (['mariadb-dump', 'mysqldump'] as $client) {
            try {
                $version = Process::timeout(5)->run([$client, '--version']);
                if (! $version->successful()) {
                    continue;
                }

                $mariaDbClient = $client === 'mariadb-dump' || str_contains(strtolower($version->output()), 'mariadb');
                $arguments = [
                    $client, '--no-defaults', '--single-transaction', '--quick', '--skip-lock-tables',
                    '--no-tablespaces', '--skip-add-locks', '--routines', '--events', '--triggers', '--hex-blob', '--comments',
                    '--dump-date', '--default-character-set='.($cfg['charset'] ?? 'utf8mb4'),
                    '--result-file='.$sqlPath, '--user='.$cfg['username'], ...$connectionOptions,
                ];
                if (! $mariaDbClient) {
                    $arguments[] = '--set-gtid-purged=OFF';
                }
                if (defined('PDO::MYSQL_ATTR_SSL_CA') && ($ca = $cfg['options'][constant('PDO::MYSQL_ATTR_SSL_CA')] ?? null)) {
                    $arguments[] = '--ssl-ca='.$ca;
                    $arguments[] = $mariaDbClient ? '--ssl-verify-server-cert' : '--ssl-mode=VERIFY_IDENTITY';
                }
                $arguments[] = '--';
                $arguments[] = $cfg['database'];

                $result = Process::timeout(180)->env(['MYSQL_PWD' => (string) ($cfg['password'] ?? '')])->run($arguments);
                clearstatcache(true, $sqlPath);
                if ($result->successful() && filesize($sqlPath) > 0) {
                    return $client;
                }
            } catch (\Throwable $e) {
                Log::warning("BackupDatabaseCommand native client [{$client}] attempt failed: ".$e->getMessage());
            }
        }

        throw new RuntimeException('Native database dump failed. Verify the MySQL or MariaDB client and its dump privileges.');
    }

    private function compressNativeSql(string $sqlPath, string $archivePath): void
    {
        $input = fopen($sqlPath, 'rb');
        $output = gzopen($archivePath, 'wb6');
        try {
            if ($input === false || $output === false) {
                throw new RuntimeException('Could not open files for native database backup compression.');
            }
            $header = "-- Dunes Discovery Database Backup (native SQL)\n";
            if (gzwrite($output, $header) !== strlen($header)) {
                throw new RuntimeException('Could not write the database backup header.');
            }

            while (! feof($input)) {
                $data = fread($input, 65536);
                if ($data === false || ($data !== '' && gzwrite($output, $data) !== strlen($data))) {
                    throw new RuntimeException('Could not finish compressing the native dump.');
                }
            }
            $closed = gzclose($output);
            $output = null;
            if (! $closed) {
                throw new RuntimeException('Could not finish writing the compressed database backup.');
            }
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                gzclose($output);
            }
        }
    }

    private function verifyReleaseSql(string $archivePath, mixed $tables): bool
    {
        if (! is_array($tables) || $tables === [] || ! collect($tables)->every(fn ($name) => is_string($name))
            || @file_get_contents($archivePath, false, null, 0, 2) !== "\x1f\x8b") {
            return false;
        }

        $input = @gzopen($archivePath, 'rb');
        if ($input === false) {
            return false;
        }
        try {
            if (gzgets($input) !== "-- Dunes Discovery Database Backup (native SQL)\n") {
                return false;
            }

            $foundTables = [];
            $foreignKeysDisabled = false;
            $foreignKeysRestored = false;
            $lastLine = '';
            while (! gzeof($input)) {
                $line = @gzgets($input, 65536);
                if ($line === false) {
                    if (! gzeof($input)) {
                        return false;
                    }
                    break;
                }
                if (preg_match('/^CREATE TABLE \x60((?:[^\x60]|\x60\x60)+)\x60\s*\(/i', $line, $match)) {
                    $foundTables[] = str_replace('``', '`', $match[1]);
                }
                if (str_starts_with($line, '/*!')) {
                    $foreignKeysDisabled = $foreignKeysDisabled || preg_match('/\bFOREIGN_KEY_CHECKS\s*=\s*0\b/i', $line);
                    $foreignKeysRestored = $foreignKeysRestored || preg_match('/\bFOREIGN_KEY_CHECKS\s*=\s*@OLD_FOREIGN_KEY_CHECKS\b/i', $line);
                }
                if (trim($line) !== '') {
                    $lastLine = $line;
                }
            }

            return $foreignKeysDisabled && $foreignKeysRestored && str_starts_with($lastLine, '-- Dump completed on ')
                && array_diff($tables, $foundTables) === [];
        } finally {
            gzclose($input);
        }
    }

    protected function tryMysqldump(string $connection): ?string
    {
        try {
            $database = DB::connection($connection);
            $cfg = $database->getConfig();
            if (empty($cfg['database']) || empty($cfg['username'])) {
                return null;
            }

            $args = [
                'mysqldump',
                '--no-defaults',
                '--single-transaction',
                '--quick',
                '--skip-lock-tables',
                '--no-tablespaces',
                '--skip-add-locks',
                ...$this->nativeConnectionOptions($database, $cfg),
                '--user='.(string) $cfg['username'],
                (string) $cfg['database'],
            ];

            $process = Process::timeout(180)->env([
                'MYSQL_PWD' => (string) ($cfg['password'] ?? ''),
            ])->run($args);

            if ($process->successful() && trim($process->output()) !== '') {
                return "-- Dunes Discovery Database Backup (mysqldump)\n-- Generated: ".now()->toIso8601String()."\n\n".$process->output();
            }
        } catch (\Throwable $e) {
            Log::warning('BackupDatabaseCommand mysqldump failed, falling back to portable PDO dump: '.$e->getMessage());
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
            $schemaName = (string) config("database.connections.{$connection}.database", '');
            foreach (Schema::connection($connection)->getTableListing($schemaName !== '' ? $schemaName : null, schemaQualified: false) as $t) {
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
