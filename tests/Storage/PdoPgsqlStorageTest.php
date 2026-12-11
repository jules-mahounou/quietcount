<?php

declare(strict_types=1);

namespace Quietcount\Tests\Storage;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_pgsql')]
final class PdoPgsqlStorageTest extends PdoServerStorageTestCase
{
    protected static function driver(): string
    {
        return 'PGSQL';
    }
}
