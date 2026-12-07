<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/** Executes parameterized SQL stored in backend/database/sql. */
final class SqlFile
{
    /** @var array<string, string> */
    private static array $queryCache = [];

    /** @return list<stdClass> */
    public static function select(string $name, array $bindings = []): array
    {
        return DB::select(self::read($name), $bindings);
    }

    public static function execute(string $name, array $bindings = []): int
    {
        return DB::affectingStatement(self::read($name), $bindings);
    }

    private static function read(string $name): string
    {
        if (! preg_match('/\A[a-z][a-z0-9_]*\/[a-z][a-z0-9_]*\z/', $name)) {
            throw new InvalidArgumentException('Invalid SQL query name.');
        }

        if (isset(self::$queryCache[$name])) {
            return self::$queryCache[$name];
        }

        $path = database_path('sql/'.$name.'.sql');
        if (! is_file($path) && str_starts_with($name, 'notifications/')) {
            $path = database_path('sql/navigation/'.$name.'.sql');
        }

        if (! is_file($path)) {
            throw new InvalidArgumentException("SQL query file not found: {$name}");
        }

        $query = file_get_contents($path);
        if ($query === false) {
            throw new InvalidArgumentException("SQL query file could not be read: {$name}");
        }

        return self::$queryCache[$name] = $query;
    }
}
