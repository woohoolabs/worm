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

    public function testManagingANewInstanceRetainsTheExplicitlyAssignedObject(): void
    {
        $map = new IdentityMap();
        $object = new stdClass();
        $map->setObject("items", "7.", $object);
        $map->setState("items", "7.", IdentityMap::STATE_NEW);
        $result = $map->createObjectFromHash("items", "7.", static function (): never {
            self::fail("The preassigned object should be retained.");
        });
        self::assertSame($object, $result);
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "7."));
    }

    public function testDirectFactoriesWithoutAnIdentityAreIndependent(): void
    {
        $map = new IdentityMap();
        $factory = static fn (): stdClass => new stdClass();
        self::assertNotSame($map->createObjectFromHash("items", "", $factory), $map->createObjectFromHash("items", "", $factory));
        self::assertSame([], $map->getMap());
    }

    public function testRemovingAnUnknownLinkIsIdempotent(): void
    {
        $map = new IdentityMap();
        $map->removeRelatedIdentity("owners", "1.", "others", "7.");
        self::assertSame([], $map->getMap());
        $map->addRelatedIdentity("owners", "1.", "items", "items", "7.", 7);
        $before = $map->getMap();
        $map->removeRelatedIdentity("owners", "1.", "others", "7.");
        self::assertSame($before, $map->getMap());
    }
}
