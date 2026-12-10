<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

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

    protected function setUp(): void
    {
        $this->map = new IdentityMap();
        $connection = new DummyConnection(writeResult: true);
        $this->persister = new Persister($connection, $this->map);
        $this->model = new RecordModel("items");
    }

    public function testArrayOnlySavePreservesTheHydratedObject(): void
    {
        $object = new stdClass();
        $this->map->addIdentity("items", "7.", $object);
        $this->persister->save($this->model, ["id" => 7], null);
        self::assertSame($object, $this->map->createObjectFromHash("items", "7.", static function (): never {
            self::fail("A saved record must retain its hydrated instance.");
        }));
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
}
