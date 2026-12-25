<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests;

use PHPUnit\Framework\TestCase;
use WoohooLabs\Larva\Query\Expression;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Tests\TestDouble\DummyConnection;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\Worm;

class WormTest extends TestCase
{
    public function testQuery(): void
    {
        $worm = $this->createWorm();

        self::assertSame("items", $worm->query(new RecordModel("items"))->getQueryBuilder()->toQuery()->getFrom()["table"] ?? null);
    }

    public function testQueryDelete(): void
    {
        $worm = $this->createWorm();

        self::assertSame("items", $worm->queryDelete(new RecordModel("items"))->getQueryBuilder()->toQuery()->getFrom());
    }

    public function testQueryInsert(): void
    {
        $worm = $this->createWorm();

        self::assertSame("items", $worm->queryInsert(new RecordModel("items"))->getQueryBuilder()->toQuery()->getInto());
    }

    public function testInsertBindsDuplicateKeyUpdatesAfterAllRows(): void
    {
        $insert = $this->createWorm()->queryInsert(new RecordModel("items"))
            ->multipleFields([
                ["id" => 1, "count" => new Expression("GREATEST(?, ?)", [5, 0])],
                ["id" => 2, "count" => 10],
            ])
            ->valuesAlias("incoming")
            ->onDuplicateKeyUpdateExpression("count", "incoming.count + ?", [7])
            ->onDuplicateKeyUpdate(["active" => true]);

        self::assertStringEndsWith(
            "VALUES (?,GREATEST(?, ?)),(?,?) AS `incoming` ON DUPLICATE KEY UPDATE `count` = incoming.count + ?, `active` = ?",
            $insert->getSql()
        );
        self::assertSame([1, 5, 0, 2, 10, 7, 1], $insert->getParams());
    }

    public function testQueryTruncate(): void
    {
        $worm = $this->createWorm();

        self::assertSame("items", $worm->queryTruncate(new RecordModel("items"))->getQueryBuilder()->toQuery()->getTable());
    }

    public function testQueryUpdate(): void
    {
        $worm = $this->createWorm();

        self::assertSame("items", $worm->queryUpdate(new RecordModel("items"))->getQueryBuilder()->toQuery()->getTable()["table"] ?? null);
    }

    public function testGetConnection(): void
    {
        $connection = new DummyConnection();
        $map = new IdentityMap();
        $worm = new Worm($connection, $map);

        self::assertSame($connection, $worm->getConnection());
    }

    public function testGetIdentityMap(): void
    {
        $connection = new DummyConnection();
        $map = new IdentityMap();
        $worm = new Worm($connection, $map);

        self::assertSame($map, $worm->getIdentityMap());
    }

    private function createWorm(): Worm
    {
        return new Worm(new DummyConnection(), new IdentityMap());
    }
}
