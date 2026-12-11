<?php

declare(strict_types=1);

namespace Quietcount\Tests\Storage;

use Quietcount\Storage\InMemoryStorage;
use Quietcount\Storage\StorageInterface;

final class InMemoryStorageTest extends StorageTestCase
{
    protected function createStorage(): StorageInterface
    {
        return new InMemoryStorage();
    }
}
