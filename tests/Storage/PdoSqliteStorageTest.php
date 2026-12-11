<?php

declare(strict_types=1);

namespace Quietcount\Tests\Storage;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Quietcount\Storage\PdoStorage;
use Quietcount\Storage\StorageInterface;

#[RequiresPhpExtension('pdo_sqlite')]
final class PdoSqliteStorageTest extends StorageTestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
    }

    protected function createStorage(): StorageInterface
    {
        $storage = new PdoStorage($this->pdo);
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

    public function testTablesUseThePrefix(): void
    {
        (new PdoStorage($this->pdo, 'stats_'))->createSchema();

        $tables = $this->pdo
            ->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")
            ->fetchAll(\PDO::FETCH_COLUMN);

        self::assertSame(['stats_daily', 'stats_salt', 'stats_seen'], $tables);
    }

    public function testAnUnsafePrefixIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PdoStorage($this->pdo, 'stats; DROP TABLE users; --');
    }
}
