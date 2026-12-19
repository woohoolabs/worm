<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;

final class CircularHydrationTest extends TestCase
{
    public function testIndirectFactoryReentryThrowsAndBothFactoriesCanRetry(): void
    {
        $map = new IdentityMap();
        $parents = new RecordModel("parents");
        $children = new RecordModel("children");
        $row = ["id" => 1];
        $map->addIdentity("parents", "1.");

        $loadChild = static function () use ($map): mixed {
            return $map->createObjectFromHash("parents", "1.", static function (): never {
                self::fail("The second parent factory must never run.");
            });
        };

        try {
            $_ = $map->createObject($parents, $row, static fn () => $map->createObject($children, $row, $loadChild));
            self::fail("A factory cycle must throw.");
        } catch (LogicException $exception) {
            self::assertStringContainsString("table 'parents'", $exception->getMessage());
            self::assertStringContainsString("identity '1.'", $exception->getMessage());
        }

        self::assertNull($map->getObject("parents", "1."));
        self::assertFalse($map->hasIdentity("children", "1."));
        $parent = $map->createObject($parents, $row, static function () use ($map, $children, $row): stdClass {
            $parent = new stdClass();
            $parent->child = $map->createObject($children, $row, static fn (): stdClass => (object) ["parent" => $parent]);

            return $parent;
        });
        self::assertSame($parent, $parent->child->parent);
        self::assertSame($parent, $map->getObject("parents", "1."));
    }

    public function testFactoriesCanNestForDifferentIdsInTheSameTable(): void
    {
        $map = new IdentityMap();
        $parent = $map->createObjectFromHash("nodes", "1.", static fn (): stdClass => (object) [
            "child" => $map->createObjectFromHash("nodes", "2.", static fn (): stdClass => new stdClass()),
        ]);

        self::assertSame($parent->child, $map->getObject("nodes", "2."));
        self::assertNotSame($parent, $parent->child);
    }

    public function testClonedMapHasIndependentActiveFactories(): void
    {
        $map = new IdentityMap();
        $node = $map->createObjectFromHash("nodes", "1.", static function () use ($map): stdClass {
            $copy = clone $map;
            $other = $copy->createObjectFromHash("nodes", "1.", static fn (): stdClass => new stdClass());

            return (object) ["other" => $other];
        });

        self::assertNotSame($node, $node->other);
        self::assertSame($node, $map->getObject("nodes", "1."));
    }
}
