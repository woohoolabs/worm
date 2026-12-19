<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\TestCase;
use stdClass;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Tests\TestDouble\DummyConnection;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;

final class ManagedObjectTest extends TestCase
{
    private IdentityMap $map;
    private Persister $persister;
    private RecordModel $model;

    #[Override]
    protected function setUp(): void
    {
        $this->map = new IdentityMap();
        $connection = new DummyConnection(writeResult: true);
        $this->persister = new Persister($connection, $this->map);
        $this->model = new RecordModel("items");
    }

    public function testArrayOnlyUpdateEvictsTheStaleObject(): void
    {
        $object = new stdClass();
        $this->map->addIdentity("items", "7.", $object);
        $this->persister->save($this->model, ["id" => 7, "name" => "updated"], null);
        self::assertNull($this->map->getObject("items", "7."));
        self::assertSame(IdentityMap::STATE_MANAGED, $this->map->getState("items", "7."));
        $replacement = new stdClass();
        self::assertSame($replacement, $this->map->createObjectFromHash("items", "7.", static fn () => $replacement));
    }

    public function testExplicitReplacementCanRepresentAnImmutableEntity(): void
    {
        $first = new stdClass();
        $replacement = new stdClass();
        $this->persister->save($this->model, ["id" => 7], $first);
        $this->map->addIdentity("notes", "7.", $first);
        $this->persister->save($this->model, ["id" => 7], $replacement);
        self::assertSame($replacement, $this->map->getObject("items", "7."));
        self::assertSame($first, $this->map->getObject("notes", "7."));
    }

    public function testSavingAnObjectFillsAnExistingPlaceholder(): void
    {
        $this->map->addIdentity("items", "7.");
        $object = new stdClass();
        $this->persister->save($this->model, ["id" => 7], $object);
        self::assertSame($object, $this->map->getObject("items", "7."));
    }

    public function testWrongOwnerCannotAttachAnExistingChild(): void
    {
        $parent = new RecordModel("parents");
        $this->map->addIdentity("items", "7.");
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->persister->saveRelatedEntity($parent, "items", ["id" => 1], ["id" => 7, "parent_id" => 2], null);
        } finally {
            self::assertSame([], $this->map->getRelatedIds("parents", "1.", "items"));
        }
    }

    public function testEquivalentIntegerAndStringForeignKeysCanBeSaved(): void
    {
        $this->persister->saveRelatedEntity(new RecordModel("parents"), "items", ["id" => 1], ["id" => 7, "parent_id" => "1"], null);
        self::assertTrue($this->map->hasRelatedIdentity("parents", "1.", "items", "7."));
    }
}
