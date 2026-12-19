<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use NoDiscard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Tests\TestDouble\DummyConnection;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;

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

    public function testCompoundIdsAreUnambiguousAndPartialRowsAreNotCached(): void
    {
        $model = new RecordModel("item", ["left", "right"]);
        $first = ["left" => "x.y", "right" => "z\0"];
        $second = ["left" => "x", "right" => "y.z\0"];
        self::assertNotSame($model->getHash($first), $model->getHash($second));
        self::assertSame($model->getHash($first), $model->getHashFromId(["right" => "z\0", "left" => "x.y"]));
        self::assertSame("", $model->getHashFromId("x"));
        self::assertSame("", $model->getHash(["left" => "x", "right" => null]));
        self::assertSame("0.", (new RecordModel("item"))->getHash(["id" => 0]));

        $map = new IdentityMap();
        $factory = static fn (): stdClass => new stdClass();
        self::assertNotSame($map->createObject($model, ["left" => "x"], $factory), $map->createObject($model, ["left" => "x"], $factory));
        self::assertSame([], $map->getMap());
    }

    public function testExplicitNullRelationshipIsIgnoredDuringHydration(): void
    {
        $map = new IdentityMap();
        $model = new RecordModel("parents");
        $object = $map->createObject($model, ["id" => 1, "items" => null], static fn (): stdClass => new stdClass());
        self::assertSame($object, $map->getObject("parents", "1."));
        self::assertTrue($map->hasObject("parents", "1."));
        self::assertSame([], $map->getRelatedIds("parents", "1.", "items"));
    }

    public function testIndependentRelationshipsWithOverlappingIds(): void
    {
        $map = new IdentityMap();
        $map->addRelatedIdentity("parent", "1.", "items", "item", "7.", 7);
        $map->addRelatedIdentity("parent", "1.", "notes", "note", "7.", 7);
        $map->addRelatedIdentity("parent", "1.", "notes", "note", "8.", 8);
        $map->removeRelatedIdentity("parent", "1.", "items", "7.");

        self::assertSame([], $map->getRelatedIds("parent", "1.", "items"));
        self::assertSame(["7." => 7, "8." => 8], $map->getRelatedIds("parent", "1.", "notes"));
    }

    public function testFailedWritesPreserveTheObjectAndRelationshipState(): void
    {
        $map = new IdentityMap();
        $persister = new Persister(new DummyConnection(), $map);
        $parent = new RecordModel("parents");
        $child = new RecordModel("items");
        $object = new stdClass();
        $map->addIdentity("items", "7.", $object);
        $map->addRelatedIdentity("parents", "1.", "items", "items", "7.", 7);
        $before = $map->getMap();

        $writes = [
            static fn () => $persister->save($child, ["id" => 8], null),
            static fn () => $persister->saveRelatedEntity($parent, "items", ["id" => 2], ["id" => 7, "parent_id" => 2], null),
            static fn () => $persister->saveRelatedEntities($parent, "items", ["id" => 1], [], []),
        ];

        foreach ($writes as $write) {
            try {
                $write();
            } catch (RuntimeException) {
                self::assertSame($before, $map->getMap());
                continue;
            }

            self::fail("A failed write must be reported.");
        }
    }

    #[NoDiscard]
    public static function parentKeys(): array
    {
        return [
            "integer" => [["id"], 42],
            "string" => [["id"], "parent"],
            "composite" => [["tenant", "id"], ["id" => "x.y", "tenant" => "a\0b"]],
        ];
    }

    /** @param array<string> $keys */
    #[DataProvider("parentKeys")]
    public function testCascadeInvalidatesOnlyTheSpecifiedParentLink(array $keys, mixed $id): void
    {
        $map = new IdentityMap();
        $parent = new RecordModel("parents", $keys);
        $hash = $parent->getHashFromId($id);
        $map->addRelatedIdentity("parents", $hash, "items", "items", "7.", 7);
        $map->addRelatedIdentity("parents", $hash, "notes", "notes", "7.", 7);
        $map->addIdentity("items", "7.", new stdClass());
        $map->addIdentity("notes", "7.", new stdClass());
        $parent->cascadeDelete(new Persister(new DummyConnection(), $map), $id);

        self::assertSame(IdentityMap::STATE_DELETED, $map->getState("items", "7."));
        self::assertFalse($map->hasObject("items", "7."));
        self::assertSame([], $map->getRelatedIds("parents", $hash, "items"));
        self::assertTrue($map->hasObject("notes", "7."));
        self::assertSame(["7." => 7], $map->getRelatedIds("parents", $hash, "notes"));
    }

    public function testRemovingAnIdentityUnlinksAllIncomingReferencesOfItsType(): void
    {
        $map = new IdentityMap();
        $map->addRelatedIdentity("parents", "1.", "items", "items", "7.", 7);
        $map->addRelatedIdentity("parents", "1.", "first", "items", "7.", 7);
        $map->addRelatedIdentity("groups", "2.", "items", "items", "7.", 7);
        $map->addRelatedIdentity("parents", "1.", "notes", "notes", "7.", 7);
        $map->addRelatedIdentity("parents", "1.", "items", "items", "8.", 8);

        $map->removeIdentity("items", "7.");
        self::assertSame(["8." => 8], $map->getRelatedIds("parents", "1.", "items"));
        self::assertSame([], $map->getRelatedIds("parents", "1.", "first"));
        self::assertSame([], $map->getRelatedIds("groups", "2.", "items"));
        self::assertSame(["7." => 7], $map->getRelatedIds("parents", "1.", "notes"));
    }

    public function testDeletedIdentityCanBeHydratedAgainWithoutItsOldObjectOrLinks(): void
    {
        $map = new IdentityMap();
        $old = new stdClass();
        $map->addIdentity("parents", "1.", $old);
        $map->addRelatedIdentity("parents", "1.", "notes", "notes", "7.", 7);
        $map->setState("parents", "1.", IdentityMap::STATE_DELETED);
        self::assertFalse($map->hasObject("parents", "1."));
        self::assertSame([], $map->getRelatedIds("parents", "1.", "notes"));
        $new = $map->createObjectFromHash("parents", "1.", static fn (): stdClass => new stdClass());
        self::assertNotSame($old, $new);
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("parents", "1."));
    }

    public function testForeignKeyObservationsInvalidateOnlyTheMatchingOwnershipColumn(): void
    {
        $map = new IdentityMap();
        $map->addRelatedIdentity("users", "1.", "created", "items", "7.", 7, ["creator" => 1]);
        $map->addRelatedIdentity("users", "1.", "approved", "items", "7.", 7, ["approver" => 1]);
        $map->addRelatedIdentity("groups", "4.", "linked", "items", "7.", 7);

        $map->observeRecord("items", "7.", ["creator" => "1"]);
        $map->observeRecord("items", "7.", ["name" => "updated"]);
        self::assertTrue($map->hasRelatedIdentity("users", "1.", "created", "7."));
        $map->observeRecord("items", "7.", ["creator" => null]);
        self::assertFalse($map->hasRelatedIdentity("users", "1.", "created", "7."));
        self::assertTrue($map->hasRelatedIdentity("users", "1.", "approved", "7."));
        self::assertTrue($map->hasRelatedIdentity("groups", "4.", "linked", "7."));
    }

    public function testRestoringASnapshotRestoresOwnershipTracking(): void
    {
        $map = new IdentityMap();
        $map->addRelatedIdentity("parents", "1.", "items", "items", "7.", 7, ["parent_id" => 1]);
        $snapshot = clone $map;
        $map->removeIdentity("parents", "1.");
        $map->restore($snapshot);
        $map->observeRecord("items", "7.", ["parent_id" => 2]);
        self::assertSame([], $map->getRelatedIds("parents", "1.", "items"));
    }
}
