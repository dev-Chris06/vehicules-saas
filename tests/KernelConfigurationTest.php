<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelConfigurationTest extends KernelTestCase
{
    public function testBusinessTimezoneIsTheProcessDefault(): void
    {
        self::bootKernel();

        self::assertSame('Africa/Porto-Novo', date_default_timezone_get());
    }
}
