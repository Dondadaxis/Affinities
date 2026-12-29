<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Tests\TestDatabaseUrl;
use PHPUnit\Framework\TestCase;

final class TestDatabaseUrlTest extends TestCase
{
    public function testIdentifiantsEncodesNeSontPasDoubleEncodes(): void
    {
        $url = TestDatabaseUrl::jetable(
            'mysql://user%40example:p%40ss%2Fword@db:3306/symfony_db?serverVersion=8.0&charset=utf8mb4'
        );

        self::assertSame(
            'mysql://user%40example:p%40ss%2Fword@db:3306/symfony_db_affinites?serverVersion=8.0&charset=utf8mb4',
            $url
        );
    }

    public function testSchemeInvalideEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TestDatabaseUrl::jetable('sqlite:///tmp/affinites.db');
    }
}
