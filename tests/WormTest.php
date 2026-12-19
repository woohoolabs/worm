<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests;

use NoDiscard;
use PHPUnit\Framework\TestCase;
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

    #[NoDiscard]
    private function createWorm(): Worm
    {
        return new Worm(new DummyConnection(), new IdentityMap());
    }
}
