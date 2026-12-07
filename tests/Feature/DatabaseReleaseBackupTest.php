<?php

namespace Tests\Feature;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Mockery;
use PDO;
use Tests\TestCase;

class DatabaseReleaseBackupTest extends TestCase
{
    private array $existingArchives = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->existingArchives = $this->archives();
    }

    protected function tearDown(): void
    {
        foreach (array_diff($this->archives(), $this->existingArchives) as $archive) {
            File::delete([$archive, $archive.'.sha256.json']);
        }

        parent::tearDown();
    }

    public function test_release_backup_requires_a_native_client_and_never_calls_the_portable_fallback(): void
    {
        $this->prepareDatabase();
        Process::fake(fn () => Process::result(exitCode: 1));

        $this->artisan('app:backup-database', ['--release' => true, '--prune' => 0])
            ->expectsOutputToContain('Native database dump failed.')
            ->assertFailed();

        $this->assertSame([], array_diff($this->archives(), $this->existingArchives));
        Process::assertRan(fn (PendingProcess $process) => $process->command === ['mysqldump', '--version']);
    }

    public function test_release_backup_archives_native_sql_and_checks_its_restore_metadata(): void
    {
        $this->prepareDatabase();
        $this->fakeMariaDbDump($this->nativeSql());

        $this->artisan('app:backup-database', ['--release' => true, '--prune' => 0])->assertSuccessful();

        $archive = $this->newArchive();
        $manifest = json_decode(File::get($archive.'.sha256.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('native-sql', $manifest['format']);
        $this->assertSame('mariadb-dump', $manifest['client']);
        $this->assertSame(hash_file('sha256', $archive), $manifest['sha256']);
        $this->assertSame(['fixture_parent', 'fixture_child'], $manifest['tables']);
        Process::assertRan(fn (PendingProcess $process) => count($process->command) > 2
            && $process->command[0] === 'mariadb-dump'
            && array_diff(['--single-transaction', '--no-tablespaces', '--routines', '--events', '--triggers', '--hex-blob'], $process->command) === []
            && ! in_array('--set-gtid-purged=OFF', $process->command, true));

        $check = ['--release' => true, '--restore-check' => $archive];
        $this->artisan('app:backup-database', $check)->assertSuccessful();

        File::append($archive, 'modified');
        $this->artisan('app:backup-database', $check)->assertFailed();
        File::delete($archive.'.sha256.json');
        $this->artisan('app:backup-database', $check)->assertFailed();
    }

    public function test_release_backup_rejects_a_dump_missing_expected_schema(): void
    {
        $this->prepareDatabase();
        $this->fakeMariaDbDump(str_replace('CREATE TABLE `fixture_child`', 'CREATE TABLE `other`', $this->nativeSql()));

        $this->artisan('app:backup-database', ['--release' => true, '--prune' => 0])
            ->expectsOutputToContain('does not contain a verified native SQL schema')
            ->assertFailed();

        $this->assertSame([], array_diff($this->archives(), $this->existingArchives));
    }

    public function test_release_backup_uses_the_socket_when_pdo_connected_over_its_default_socket(): void
    {
        $this->prepareDatabase('', 'Localhost via UNIX socket');
        $this->fakeMariaDbDump($this->nativeSql());

        $this->artisan('app:backup-database', ['--release' => true, '--prune' => 0])->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process) => in_array('--protocol=SOCKET', $process->command, true)
            && ! in_array('--host=localhost', $process->command, true)
            && ! in_array('--port=3306', $process->command, true));
    }

    public function test_release_backup_preserves_tcp_when_pdo_connected_over_tcp(): void
    {
        $this->prepareDatabase('', 'localhost via TCP/IP');
        $this->fakeMariaDbDump($this->nativeSql());

        $this->artisan('app:backup-database', ['--release' => true, '--prune' => 0])->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process) => array_diff(
            ['--protocol=TCP', '--host=localhost', '--port=3306'], $process->command,
        ) === []);
    }

    private function prepareDatabase(string $socket = '/tmp/synthetic-backup.sock', string $connectionStatus = ''): void
    {
        config(['database.default' => 'release_test', 'database.connections.release_test.driver' => 'mariadb']);
        $connection = Mockery::mock(Connection::class);
        $schema = Mockery::mock(Builder::class);
        $connection->shouldReceive('getConfig')->once()->andReturn([
            'database' => 'synthetic_backup',
            'username' => 'synthetic_user',
            'unix_socket' => $socket,
            'host' => 'localhost',
            'port' => 3306,
        ]);
        if ($socket === '') {
            $pdo = Mockery::mock(PDO::class);
            $pdo->shouldReceive('getAttribute')->with(PDO::ATTR_CONNECTION_STATUS)->once()->andReturn($connectionStatus);
            $connection->shouldReceive('getPdo')->once()->andReturn($pdo);
        }
        $connection->shouldReceive('getSchemaBuilder')->once()->andReturn($schema);
        $schema->shouldReceive('getTables')->with('synthetic_backup')->once()->andReturn([
            ['name' => 'fixture_parent', 'engine' => 'InnoDB'],
            ['name' => 'fixture_child', 'engine' => 'InnoDB'],
        ]);
        DB::shouldReceive('connection')->with('release_test')->once()->andReturn($connection);
        DB::shouldReceive('getConnections')->andReturn([]);
    }

    private function fakeMariaDbDump(string $sql): void
    {
        Process::fake(function (PendingProcess $process) use ($sql) {
            if ($process->command === ['mariadb-dump', '--version']) {
                return Process::result(output: 'mariadb-dump from MariaDB');
            }

            foreach ($process->command as $argument) {
                if (str_starts_with($argument, '--result-file=')) {
                    File::put(substr($argument, strlen('--result-file=')), $sql);

                    return Process::result();
                }
            }

            return Process::result(exitCode: 1);
        });
    }

    private function nativeSql(): string
    {
        return <<<'SQL'
            /*M!999999\- enable the sandbox mode */
            -- MariaDB dump
            /*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
            CREATE TABLE `fixture_parent` (`id` int PRIMARY KEY);
            INSERT INTO `fixture_parent` VALUES (1);
            CREATE TABLE `fixture_child` (`parent_id` int, FOREIGN KEY (`parent_id`) REFERENCES `fixture_parent` (`id`));
            /*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
            -- Dump completed on 2026-12-07 00:00:00
            SQL;
    }

    private function newArchive(): string
    {
        $archives = array_values(array_diff($this->archives(), $this->existingArchives));
        $this->assertCount(1, $archives);

        return $archives[0];
    }

    private function archives(): array
    {
        return glob(storage_path('app/backups/db-backup-*.sql.gz')) ?: [];
    }
}
