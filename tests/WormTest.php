<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests;

use PHPUnit\Framework\TestCase;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Tests\TestDouble\DummyConnection;
use WoohooLabs\Worm\Tests\TestDouble\DummyModel;
use WoohooLabs\Worm\Worm;

class WormTest extends TestCase
{
    public function testQuery(): void
    {
        $worm = $this->createWorm();

        $worm->query(new DummyModel());

        $this->expectNotToPerformAssertions();
    }

    public function testQueryDelete(): void
    {
        $worm = $this->createWorm();

        $worm->queryDelete(new DummyModel());

        $this->expectNotToPerformAssertions();
    }

    public function testQueryInsert(): void
    {
        $worm = $this->createWorm();

        $worm->queryInsert(new DummyModel());

        $this->expectNotToPerformAssertions();
    }

    public function testQueryTruncate(): void
    {
        $worm = $this->createWorm();

        $worm->queryTruncate(new DummyModel());

        $this->expectNotToPerformAssertions();
    }

    public function testQueryUpdate(): void
    {
        $worm = $this->createWorm();

        $worm->queryUpdate(new DummyModel());

        $this->expectNotToPerformAssertions();
    }

    public function testGetConnection(): void
    {
        $worm = $this->createWorm();

        $worm->getConnection();

        $this->expectNotToPerformAssertions();
    }

    public function testGetIdentityMap(): void
    {
        $worm = $this->createWorm();

        $worm->getIdentityMap();

        $this->expectNotToPerformAssertions();
    }

    private function createWorm(): Worm
    {
        return new Worm(new DummyConnection(), new IdentityMap());
    }
}
