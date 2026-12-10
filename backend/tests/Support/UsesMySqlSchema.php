<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Loads the raw MySQL schema once per test run and rolls back each test's data changes. */
trait UsesMySqlSchema
{
    private static bool $testSchemaInitialized = false;

    private ?Connection $testDatabaseConnection = null;

    protected function setUpUsesMySqlSchema(): void
    {
        if (! static::$testSchemaInitialized) {
            $this->rebuildTestSchema();
            static::$testSchemaInitialized = true;
        }

        $this->testDatabaseConnection = DB::connection('mysql');
        $this->testDatabaseConnection->beginTransaction();
    }

    protected function tearDownUsesMySqlSchema(): void
    {
        if ($this->testDatabaseConnection?->transactionLevel() > 0) {
            $this->testDatabaseConnection->rollBack();
        }
    }

    private function rebuildTestSchema(): void
    {
        $databaseName = (string) config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || $databaseName !== 'recreo_test') {
            throw new RuntimeException('Tests may only rebuild the dedicated recreo_test MySQL database.');
        }

        $connection = DB::connection('mysql');
        $connectedDatabase = (string) $connection->selectOne('SELECT DATABASE() AS database_name')->database_name;
        if ($connectedDatabase !== 'recreo_test') {
            throw new RuntimeException('The active MySQL connection must point to recreo_test before schema setup.');
        }

        $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            $views = [];
            $tables = [];
            foreach ($connection->select('SHOW FULL TABLES') as $entry) {
                $values = array_values((array) $entry);
                $objectName = (string) $values[0];
                $objectType = strtoupper((string) ($values[1] ?? 'BASE TABLE'));
                if ($objectType === 'VIEW') {
                    $views[] = $objectName;
                } else {
                    $tables[] = $objectName;
                }
            }

            foreach ($views as $viewName) {
                $quotedViewName = str_replace('`', '``', $viewName);
                $connection->statement('DROP VIEW IF EXISTS `'.$quotedViewName.'`');
            }

            foreach ($tables as $tableName) {
                $quotedTableName = str_replace('`', '``', $tableName);
                $connection->statement('DROP TABLE IF EXISTS `'.$quotedTableName.'`');
            }
        } finally {
            $connection->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $schema = file_get_contents(base_path('database/mysql_schema.sql'));
        if ($schema === false) {
            throw new RuntimeException('Unable to read database/mysql_schema.sql for tests.');
        }

        $schema = preg_replace(
            '/CREATE DATABASE IF NOT EXISTS recreo\s+CHARACTER SET utf8mb4\s+COLLATE utf8mb4_unicode_ci;\s*/i',
            '',
            $schema,
            1,
        );
        $schema = preg_replace('/^USE recreo;\s*$/mi', '', $schema, 1);
        if ($schema === null || str_contains($schema, 'USE recreo;')) {
            throw new RuntimeException('Unable to adapt the application schema for the dedicated test database.');
        }

        $delimiter = ';';
        $statementBuffer = '';
        foreach (preg_split('/\R/', $schema) as $line) {
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $matches) === 1) {
                $delimiter = $matches[1];

                continue;
            }

            $statementBuffer .= $line."\n";
            if (str_ends_with(rtrim($line), $delimiter)) {
                $statement = trim(substr(rtrim($statementBuffer), 0, -strlen($delimiter)));
                if ($statement !== '') {
                    DB::unprepared($statement);
                }
                $statementBuffer = '';
            }
        }

        if (trim($statementBuffer) !== '') {
            throw new RuntimeException('The application schema ended with an incomplete SQL statement.');
        }
    }
}
