<?php

declare(strict_types=1);

namespace Quietcount\Storage;

use Quietcount\PageStats;

/**
 * Storage in an SQL database through PDO: SQLite, MySQL/MariaDB or PostgreSQL.
 *
 * Three tables, all prefixed with $prefix:
 *   - daily: views and unique visitors per page and per day (kept);
 *   - seen:  anonymous fingerprints of the current day (purged daily);
 *   - salt:  the random salt of each day (purged daily).
 *
 * Call createSchema() once, at installation.
 */
final class PdoStorage implements StorageInterface
{
    private readonly string $driver;
    private readonly string $daily;
    private readonly string $seen;
    private readonly string $salt;

    public function __construct(
        private readonly \PDO $pdo,
        string $prefix = 'quietcount_',
    ) {
        if (!preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new \InvalidArgumentException('The table prefix may only contain letters, digits and underscores.');
        }

        $driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new \InvalidArgumentException(sprintf('Unsupported PDO driver "%s" (supported: sqlite, mysql, pgsql).', $driver));
        }

        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->driver = $driver;
        $this->daily = $prefix . 'daily';
        $this->seen = $prefix . 'seen';
        $this->salt = $prefix . 'salt';
    }

    /**
     * Creates the tables if they do not exist yet.
     */
    public function createSchema(): void
    {
        // utf8mb4_bin: page keys are compared exactly, case included.
        $mysql = $this->driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';

        $this->pdo->exec(sprintf(
            'CREATE TABLE IF NOT EXISTS %s (
                page_key VARCHAR(255) NOT NULL,
                day CHAR(10) NOT NULL,
                views INTEGER NOT NULL DEFAULT 0,
                visitors INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (page_key, day)
            )%s',
            $this->daily,
            $mysql,
        ));
        $this->pdo->exec(sprintf(
            'CREATE TABLE IF NOT EXISTS %s (
                fingerprint CHAR(32) NOT NULL PRIMARY KEY,
                day CHAR(10) NOT NULL
            )%s',
            $this->seen,
            $mysql,
        ));
        $this->pdo->exec(sprintf(
            'CREATE TABLE IF NOT EXISTS %s (
                day CHAR(10) NOT NULL PRIMARY KEY,
                salt CHAR(64) NOT NULL
            )%s',
            $this->salt,
            $mysql,
        ));

        // Indexes on "day": period reports and the daily purge.
        if ($this->driver === 'mysql') {
            $this->createMysqlIndex($this->daily, $this->daily . '_day');
            $this->createMysqlIndex($this->seen, $this->seen . '_day');
        } else {
            $this->pdo->exec(sprintf('CREATE INDEX IF NOT EXISTS %1$s_day ON %1$s (day)', $this->daily));
            $this->pdo->exec(sprintf('CREATE INDEX IF NOT EXISTS %1$s_day ON %1$s (day)', $this->seen));
        }
    }

    public function increment(string $key, string $day, bool $unique): void
    {
        $visitors = $unique ? 1 : 0;

        if ($this->driver === 'mysql') {
            $sql = sprintf(
                'INSERT INTO %s (page_key, day, views, visitors) VALUES (?, ?, 1, ?)
                 ON DUPLICATE KEY UPDATE views = views + 1, visitors = visitors + ?',
                $this->daily,
            );
            $this->pdo->prepare($sql)->execute([$key, $day, $visitors, $visitors]);

            return;
        }

        $sql = sprintf(
            'INSERT INTO %1$s (page_key, day, views, visitors) VALUES (?, ?, 1, ?)
             ON CONFLICT (page_key, day) DO UPDATE
             SET views = %1$s.views + 1, visitors = %1$s.visitors + excluded.visitors',
            $this->daily,
        );
        $this->pdo->prepare($sql)->execute([$key, $day, $visitors]);
    }

    public function markSeen(string $fingerprint, string $day): bool
    {
        $statement = $this->pdo->prepare($this->insertIgnore($this->seen, 'fingerprint, day'));
        $statement->execute([$fingerprint, $day]);

        return $statement->rowCount() === 1;
    }

    public function salt(string $day): string
    {
        // Two requests may create the salt at the same time: the first insert
        // wins, and both read back the same value.
        $this->pdo->prepare($this->insertIgnore($this->salt, 'day, salt'))
            ->execute([$day, bin2hex(random_bytes(32))]);

        $statement = $this->pdo->prepare(sprintf('SELECT salt FROM %s WHERE day = ?', $this->salt));
        $statement->execute([$day]);

        return (string) $statement->fetchColumn();
    }

    public function purgeBefore(string $day): void
    {
        $this->pdo->prepare(sprintf('DELETE FROM %s WHERE day < ?', $this->seen))->execute([$day]);
        $this->pdo->prepare(sprintf('DELETE FROM %s WHERE day < ?', $this->salt))->execute([$day]);
    }

    public function stats(string $key, ?string $from = null, ?string $to = null): PageStats
    {
        [$where, $params] = $this->period($from, $to);
        $statement = $this->pdo->prepare(sprintf(
            'SELECT COALESCE(SUM(views), 0), COALESCE(SUM(visitors), 0) FROM %s WHERE page_key = ?%s',
            $this->daily,
            $where,
        ));
        $statement->execute([$key, ...$params]);
        $row = $statement->fetch(\PDO::FETCH_NUM) ?: [0, 0];

        return new PageStats($key, (int) $row[0], (int) $row[1]);
    }

    public function top(int $limit, ?string $from = null, ?string $to = null): array
    {
        [$where, $params] = $this->period($from, $to);
        $statement = $this->pdo->prepare(sprintf(
            'SELECT page_key, SUM(views) AS total_views, SUM(visitors) AS total_visitors
             FROM %s WHERE 1 = 1%s
             GROUP BY page_key
             ORDER BY total_views DESC, page_key ASC
             LIMIT %d',
            $this->daily,
            $where,
            max(0, $limit),
        ));
        $statement->execute($params);

        $top = [];
        foreach ($statement->fetchAll(\PDO::FETCH_NUM) as $row) {
            $top[] = new PageStats((string) $row[0], (int) $row[1], (int) $row[2]);
        }

        return $top;
    }

    /**
     * @return array{0: string, 1: list<string>} SQL condition and its parameters.
     */
    private function period(?string $from, ?string $to): array
    {
        $where = '';
        $params = [];
        if ($from !== null) {
            $where .= ' AND day >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $where .= ' AND day <= ?';
            $params[] = $to;
        }

        return [$where, $params];
    }

    /**
     * INSERT that silently does nothing when the primary key already exists.
     */
    private function insertIgnore(string $table, string $columns): string
    {
        $placeholders = implode(', ', array_fill(0, substr_count($columns, ',') + 1, '?'));

        return match ($this->driver) {
            'mysql' => sprintf('INSERT IGNORE INTO %s (%s) VALUES (%s)', $table, $columns, $placeholders),
            'sqlite' => sprintf('INSERT OR IGNORE INTO %s (%s) VALUES (%s)', $table, $columns, $placeholders),
            'pgsql' => sprintf('INSERT INTO %s (%s) VALUES (%s) ON CONFLICT DO NOTHING', $table, $columns, $placeholders),
        };
    }

    private function createMysqlIndex(string $table, string $index): void
    {
        // MySQL has no CREATE INDEX IF NOT EXISTS (MariaDB does).
        $statement = $this->pdo->prepare(sprintf('SHOW INDEX FROM %s WHERE Key_name = ?', $table));
        $statement->execute([$index]);
        if ($statement->fetch() === false) {
            $this->pdo->exec(sprintf('CREATE INDEX %s ON %s (day)', $index, $table));
        }
    }
}
