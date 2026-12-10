<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Worm;

final class TransactionTest extends TestCase
{
    public function testFailedBeginSkipsTheCallbackAndRollback(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection
            ->expects(self::once())
            ->method("beginTransaction")
            ->willReturn(false);
        $connection
            ->expects(self::never())
            ->method("rollback");
        $worm = new Worm($connection, new IdentityMap());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Failed to begin");
        $worm->transaction(static function (): never {
            self::fail("A failed begin must skip the callback.");
        });
    }

    public function testFailedCommitRollsBackAndRestoresObjectIdentity(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection
            ->method("beginTransaction")
            ->willReturn(true);
        $connection
            ->expects(self::once())
            ->method("commit")
            ->willReturn(false);
        $connection
            ->expects(self::once())
            ->method("rollback")
            ->willReturn(true);
        $map = new IdentityMap();
        $object = new stdClass();
        $map->addIdentity("items", "7.", $object);
        $worm = new Worm($connection, $map);
        $this->expectExceptionMessage("Failed to commit");
        try {
            $worm->transaction(static fn () => $map->clear());
        } finally {
            self::assertSame($object, $map->getObject("items", "7."));
        }
    }

    public function testFailedRollbackRetainsTheSnapshotForARetry(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection
            ->method("beginTransaction")
            ->willReturn(true);
        $connection
            ->expects(self::exactly(2))
            ->method("rollback")
            ->willReturn(false, true);
        $map = new IdentityMap();
        $worm = new Worm($connection, $map);
        $worm->beginTransaction();
        $map->addIdentity("items", "7.");
        try {
            $worm->rollback();
            self::fail("A failed rollback must be reported.");
        } catch (RuntimeException $exception) {
            self::assertSame("Failed to roll back the transaction.", $exception->getMessage());
            self::assertTrue($map->hasIdentity("items", "7."));
        }
        $worm->rollback();
        self::assertFalse($map->hasIdentity("items", "7."));
    }
}
