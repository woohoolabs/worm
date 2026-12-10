<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use PHPUnit\Framework\TestCase;
use stdClass;
use WoohooLabs\Worm\Execution\IdentityMap;

final class IdentityMapRegressionTest extends TestCase
{
    public function testCreatingAnObjectFillsTheManagedPlaceholderOnlyOnce(): void
    {
        $map = new IdentityMap();
        $map->addRelatedIdentity("parent", "1.", "items", "item", "7.", 7);
        $first = $map->createObjectFromHash("parent", "1.", static fn (): stdClass => new stdClass());
        $map->addIdentity("parent", "1.");
        $again = $map->createObjectFromHash("parent", "1.", static function (): never {
            self::fail("A managed instance must be reused.");
        });

        self::assertSame($first, $again);
        self::assertSame(["7." => 7], $map->getRelatedIds("parent", "1.", "items"));
    }
}
