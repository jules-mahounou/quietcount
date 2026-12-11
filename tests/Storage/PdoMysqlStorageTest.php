<?php

declare(strict_types=1);

namespace Quietcount\Tests\Storage;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_mysql')]
final class PdoMysqlStorageTest extends PdoServerStorageTestCase
{
    protected static function driver(): string
    {
        return 'MYSQL';
    }
}
