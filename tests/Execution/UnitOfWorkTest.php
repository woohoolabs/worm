<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Tests\TestDouble\DummyConnection;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\Worm;

final class UnitOfWorkTest extends TestCase
{
    public function testFlushExecutesInOrderUsingTheRegisteredRecords(): void
    {
        $map = new IdentityMap();
        $worm = new Worm(new DummyConnection(true), $map);
        $parent = new RecordModel("parents");
        $work = $worm->newUnitOfWork();
        $record = ["id" => 1];
        $entity = new stdClass();
        $work->save($parent, $record, $entity);
        $work->saveRelatedEntities($parent, "items", $record, relatedRecords: [["id" => 10]]);
        $work->save(new RecordModel("notes"), ["id" => 2]);
        $work->delete(new RecordModel("notes"), 2);
        $record["id"] = 9;

        self::assertSame([], $map->getMap());
        $work->flush();
        self::assertSame($entity, $map->getObject("parents", "1."));
        self::assertFalse($map->hasIdentity("parents", $parent->getHash($record)));
        self::assertTrue($map->hasRelatedIdentity("parents", "1.", "items", "10."));
        self::assertSame(IdentityMap::STATE_DELETED, $map->getState("notes", "2."));
        $this->expectException(LogicException::class);
        $work->flush();
    }

    public function testCustomOperationCanRejectAndRollBackEarlierModelWrites(): void
    {
        $map = new IdentityMap();
        $worm = new Worm(new DummyConnection(true), $map);
        $work = $worm->newUnitOfWork();
        $model = new RecordModel("items");
        $entity = new stdClass();
        $work->save($model, ["id" => 1], $entity);
        $work->enqueue(static function (Worm $writer) use ($worm, $entity): void {
            self::assertSame($worm, $writer);
            self::assertSame($entity, $writer->getIdentityMap()->getObject("items", "1."));

            throw new RuntimeException("Conditional write failed.");
        });
        $work->enqueue(static function (): void {
            self::fail("Operations after the failure must not run.");
        });

        self::assertSame([], $map->getMap());
        try {
            $work->flush();
            self::fail("The failed condition must abort the flush.");
        } catch (RuntimeException $exception) {
            self::assertSame("Conditional write failed.", $exception->getMessage());
        }
        self::assertSame([], $map->getMap());

        $this->expectException(LogicException::class);
        $work->flush();
    }

    public function testFailedWorkCannotBeReplayed(): void
    {
        $worm = new Worm(new DummyConnection(), new IdentityMap());
        $work = $worm->newUnitOfWork();
        $work->save(new RecordModel("items"), ["id" => 1]);
        try {
            $work->flush();
            self::fail("A failed write must be reported.");
        } catch (RuntimeException $exception) {
            self::assertSame("Failed to insert the record.", $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $work->save(new RecordModel("items"), ["id" => 2]);
    }

    public function testEmptyFlushClosesWithoutStartingATransaction(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection
            ->expects(self::never())
            ->method("beginTransaction");
        $worm = new Worm($connection, new IdentityMap());
        $work = $worm->newUnitOfWork();
        $work->flush();
        $this->expectException(LogicException::class);
        $work->flush();
    }
}
