<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\Worm;

final class TransactionTest extends TestCase
{
    public function testFailedBeginSkipsTheCallbackAndRollback(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection
            ->expects(self::once())
            ->method("beginTransaction")
            ->willThrowException(new RuntimeException("Failed to begin the transaction."));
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

    public function testFailedCommitRestoresTheRecordButDetachesMutableObjects(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection
            ->expects(self::once())
            ->method("commit")
            ->willThrowException(new RuntimeException("Failed to commit the transaction."));
        $connection
            ->expects(self::once())
            ->method("rollback");
        $map = new IdentityMap(trackChanges: true);
        $object = new stdClass();
        $object->name = "old";
        $map->addIdentity("items", "7.", $object);
        $map->rememberRecord("items", "7.", ["id" => 7, "name" => "old"]);
        $worm = new Worm($connection, $map);
        $this->expectExceptionMessage("Failed to commit");
        try {
            $worm->transaction(static function () use ($map, $object): void {
                $object->name = "changed";
                $map->clear();
            });
        } finally {
            self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "7."));
            self::assertNull($map->getObject("items", "7."));
            self::assertSame([], $map->getChangedColumns(new RecordModel("items"), "7.", ["id" => 7, "name" => "old"]));
        }
    }

    public function testFailedRollbackRetainsTheSnapshotForARetry(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $attempts = 0;
        $failure = new RuntimeException("Rollback failed.");
        $connection
            ->expects(self::exactly(2))
            ->method("rollback")
            ->willReturnCallback(static function () use (&$attempts, $failure): void {
                if (++$attempts === 1) {
                    throw $failure;
                }
            });
        $map = new IdentityMap();
        $worm = new Worm($connection, $map);
        $worm->beginTransaction();
        $map->addIdentity("items", "7.");
        try {
            $worm->rollback();
            self::fail("A failed rollback must be reported.");
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
            self::assertTrue($map->hasIdentity("items", "7."));
        }
        $worm->rollback();
        self::assertFalse($map->hasIdentity("items", "7."));
    }
}
