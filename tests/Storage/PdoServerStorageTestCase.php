<?php

declare(strict_types=1);

namespace Quietcount\Tests\Storage;

use Quietcount\Storage\PdoStorage;
use Quietcount\Storage\StorageInterface;

/**
 * Runs the storage contract against a real database server.
 *
 * The connection comes from environment variables, set by the CI workflow;
 * without them the tests are skipped:
 *   QUIETCOUNT_<DRIVER>_DSN, QUIETCOUNT_<DRIVER>_USER, QUIETCOUNT_<DRIVER>_PASSWORD
 */
abstract class PdoServerStorageTestCase extends StorageTestCase
{
    private const PREFIX = 'quietcount_test_';

    private \PDO $pdo;

    /** "MYSQL" or "PGSQL": the middle part of the environment variable names. */
    abstract protected static function driver(): string;

    protected function setUp(): void
    {
        $driver = static::driver();
        $dsn = getenv("QUIETCOUNT_{$driver}_DSN");
        if ($dsn === false || $dsn === '') {
            self::markTestSkipped("QUIETCOUNT_{$driver}_DSN is not set.");
        }

        $this->pdo = new \PDO(
            $dsn,
            getenv("QUIETCOUNT_{$driver}_USER") ?: null,
            getenv("QUIETCOUNT_{$driver}_PASSWORD") ?: null,
        );

        // Each test starts from empty tables.
        foreach (['daily', 'seen', 'salt'] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS ' . self::PREFIX . $table);
        }
    }

    protected function createStorage(): StorageInterface
    {
        $storage = new PdoStorage($this->pdo, self::PREFIX);
        $storage->createSchema();

        return $storage;
    }

    public function testCreateSchemaCanRunTwice(): void
    {
        $storage = $this->createStorage();
        $storage->createSchema();
        $storage->increment('/about', '2026-03-01', true);

        self::assertSame(1, $storage->stats('/about')->views);
    }
}
