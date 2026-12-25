<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchemaCache
{
    /**
     * @var array<string, bool>
     */
    protected static array $tables = [];

    /**
     * @var array<string, bool>
     */
    protected static array $columns = [];

    /**
     * Memoized Schema::hasTable() for hot HTTP paths.
     * Bypasses static caching during PHPUnit runs (where tests may drop/recreate tables mid-test)
     * and never caches negative results in CLI/queue workers so rolling migrations appear immediately.
     */
    public static function hasTable(string $table, ?string $connection = null): bool
    {
        if (app()->runningUnitTests()) {
            return $connection !== null
                ? Schema::connection($connection)->hasTable($table)
                : Schema::hasTable($table);
        }

        $connName = $connection ?: (string) DB::getDefaultConnection();
        $key = $connName.':'.$table;

        if (array_key_exists($key, self::$tables)) {
            return self::$tables[$key];
        }

        $exists = $connection !== null
            ? Schema::connection($connection)->hasTable($table)
            : Schema::hasTable($table);

        if ($exists || ! app()->runningInConsole()) {
            self::$tables[$key] = $exists;
        }

        return $exists;
    }

    /**
     * Memoized Schema::hasColumn() for hot HTTP paths.
     */
    public static function hasColumn(string $table, string $column, ?string $connection = null): bool
    {
        if (app()->runningUnitTests()) {
            return $connection !== null
                ? Schema::connection($connection)->hasColumn($table, $column)
                : Schema::hasColumn($table, $column);
        }

        $connName = $connection ?: (string) DB::getDefaultConnection();
        $key = $connName.':'.$table.':'.$column;

        if (array_key_exists($key, self::$columns)) {
            return self::$columns[$key];
        }

        $exists = $connection !== null
            ? Schema::connection($connection)->hasColumn($table, $column)
            : Schema::hasColumn($table, $column);

        if ($exists || ! app()->runningInConsole()) {
            self::$columns[$key] = $exists;
        }

        return $exists;
    }

    /**
     * Clear all memoized table and column lookups.
     */
    public static function flush(): void
    {
        self::$tables = [];
        self::$columns = [];
    }
}
