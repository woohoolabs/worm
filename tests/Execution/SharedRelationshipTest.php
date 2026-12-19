<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use LogicException;
use NoDiscard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Tests\TestDouble\DummyConnection;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;

final class SharedRelationshipTest extends TestCase
{
    #[NoDiscard]
    public static function sharedCollections(): array
    {
        return [["reference"], ["linked"]];
    }

    #[DataProvider("sharedCollections")]
    public function testReplacingSharedCollectionIsRejectedBeforeTheFirstWrite(string $relationship): void
    {
        $map = new IdentityMap();
        $persister = new Persister(new DummyConnection(), $map);
        $this->expectException(LogicException::class);
        $persister->saveRelatedEntities(new RecordModel("parents"), $relationship, ["id" => 1], [["id" => 7]], []);
    }

    public function testSavingAThroughTargetRequiresAnExplicitJunctionRecord(): void
    {
        $persister = new Persister(new DummyConnection(), new IdentityMap());
        $this->expectException(LogicException::class);
        $persister->saveRelatedEntity(new RecordModel("parents"), "linked", ["id" => 1], ["id" => 7], null);
    }

    public function testDeletingOneOwnerPreservesSharedTargetsAndOtherOwners(): void
    {
        $map = new IdentityMap();
        $target = new stdClass();
        $map->addIdentity("items", "7.", $target);
        $map->addRelatedIdentity("parents", "1.", "linked", "items", "7.", 7);
        $map->addRelatedIdentity("parents", "2.", "linked", "items", "7.", 7);
        $persister = new Persister(new DummyConnection(writeResult: true), $map);
        $persister->delete(new RecordModel("parents"), 1);

        self::assertSame($target, $map->getObject("items", "7."));
        self::assertTrue($map->hasRelatedIdentity("parents", "2.", "linked", "7."));
        self::assertSame([], $map->getRelatedIds("parents", "1.", "linked"));
    }
}
