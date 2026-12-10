<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use PHPUnit\Framework\TestCase;
use stdClass;
use WoohooLabs\Worm\Execution\IdentityMap;

class IdentityMapTest extends TestCase
{
    public function testHasObjectWhenFalse(): void
    {
        $identityMap = new IdentityMap();

        $this->assertFalse($identityMap->hasObject("abc", "123"));
    }

    public function testHasObjectWhenTrue(): void
    {
        $identityMap = new IdentityMap();
        $identityMap->addIdentity("abc", "123", new stdClass());

        $this->assertTrue($identityMap->hasObject("abc", "123"));
    }

    public function testCreateObjectFromHashReusesAnArrayResult(): void
    {
        $identityMap = new IdentityMap();
        $result = $identityMap->createObjectFromHash("datasets", "123", static fn (): array => [new stdClass()]);

        self::assertSame($result, $identityMap->createObjectFromHash("datasets", "123", static fn (): array => []));
    }
}
