<?php

namespace App\Services\Backups;

use Generator;
use Illuminate\Database\Connection;

/**
 * The database as SQL statements, read in PHP (shared hosting often blocks
 * mysqldump): for each table, DROP and CREATE, then INSERTs in batches of
 * about 1 MB so no statement passes the server's packet limit. Temporary
 * tables (sessions, cache, queued jobs) keep their structure but not their
 * rows. Run inside a transaction for one consistent snapshot.
 */
final class DatabaseDumper
{
    private const BATCH_BYTES = 1_000_000;

    private const PAGE = 500;

    /**
     * @return Generator<int, string>
     */
    public function statements(Connection $db): Generator
    {
        /** @var list<string> $skipData */
        $skipData = config('lumora.backups.skip_data');

        yield 'SET NAMES utf8mb4';
        yield 'SET FOREIGN_KEY_CHECKS=0';

        foreach (self::tables($db) as $table) {
            $quoted = '`'.str_replace('`', '``', $table).'`';
            $create = (array) $db->selectOne("SHOW CREATE TABLE {$quoted}");

            yield "DROP TABLE IF EXISTS {$quoted}";
            yield (string) ($create['Create Table'] ?? '');

            if (in_array($table, $skipData, true)) {
                continue;
            }

            $keys = self::primaryKey($db, $table);
            $pdo = $db->getPdo();
            $columns = null;
            $values = [];
            $bytes = 0;

            for ($offset = 0; ; $offset += self::PAGE) {
                $query = $db->table($table)->offset($offset)->limit(self::PAGE);
                foreach ($keys as $key) {
                    $query->orderBy($key);
                }
                $rows = $query->get();
                if ($rows->isEmpty()) {
                    break;
                }

                foreach ($rows as $row) {
                    $row = (array) $row;
                    $columns ??= '('.implode(', ', array_map(fn (string $c): string => '`'.str_replace('`', '``', $c).'`', array_keys($row))).')';
                    $tuple = '('.implode(', ', array_map(fn ($v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                    $values[] = $tuple;
                    $bytes += strlen($tuple);

                    if ($bytes >= self::BATCH_BYTES) {
                        yield "INSERT INTO {$quoted} {$columns} VALUES ".implode(', ', $values);
                        [$values, $bytes] = [[], 0];
                    }
                }
            }

            if ($values !== []) {
                yield "INSERT INTO {$quoted} {$columns} VALUES ".implode(', ', $values);
            }
        }

        yield 'SET FOREIGN_KEY_CHECKS=1';
    }

    /**
     * @return list<string>
     */
    public static function tables(Connection $db): array
    {
        $tables = [];
        foreach ($db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $tables[] = (string) array_values((array) $row)[0];
        }
        sort($tables);

        return $tables;
    }

    /**
     * @return list<string>
     */
    private static function primaryKey(Connection $db, string $table): array
    {
        $keys = [];
        foreach ($db->select('SHOW KEYS FROM `'.str_replace('`', '``', $table)."` WHERE Key_name = 'PRIMARY'") as $row) {
            $row = (array) $row;
            $keys[(int) $row['Seq_in_index']] = (string) $row['Column_name'];
        }
        ksort($keys);

        return array_values($keys);
    }
}
