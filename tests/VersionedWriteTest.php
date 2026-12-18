<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Driver\MySql\MySqlDriver;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\VersionConflict;
use WoohooLabs\Worm\Worm;

use const PHP_INT_MAX;

final class VersionedWriteTest extends TestCase
{
    /** @param array<string, mixed> $record */
    #[TestWith([[], 1, "version"])]
    #[TestWith([["id" => 1], -1, "version"])]
    #[TestWith([["id" => 1], PHP_INT_MAX, "version"])]
    #[TestWith([["id" => 1, "version" => 1], 1, "version"])]
    #[TestWith([["id" => 1, "version" => 3], 1, "version"])]
    #[TestWith([["id" => 1, "version" => null], 1, "version"])]
    #[TestWith([["id" => 1], 0, "id"])]
    #[TestWith([["id" => 1], 0, "ID"])]
    #[TestWith([["id" => 1], 0, ""])]
    public function testRejectInvalidUpdateBeforeWriting(array $record, int $expected, string $column): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->method("beginTransaction")->willReturn(true);
        $connection->expects(self::never())->method("executeStatement");
        $connection->expects(self::once())->method("rollback")->willReturn(true);
        $this->expectException(InvalidArgumentException::class);
        (new Worm($connection, new IdentityMap()))->updateVersioned(new RecordModel("items"), $record, $expected, $column);
    }

    public function testAnUpdateReplacesOrEvictsTheOldInstanceAfterSuccess(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->method("beginTransaction")->willReturn(true);
        $connection->method("commit")->willReturn(true);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $connection->expects(self::exactly(2))->method("executeStatement")->willReturn(1);
        $connection->expects(self::never())->method("fetchColumn");
        $worm = new Worm($connection, $map = new IdentityMap());
        $model = new RecordModel("items");
        $hash = $model->getHashFromId(7);
        $entity = new stdClass();
        $worm->updateVersioned($model, ["id" => 7], 1, entity: $entity);
        self::assertSame($entity, $map->getObject("items", $hash));
        $worm->updateVersioned($model, ["id" => 7], 2);
        self::assertNull($map->getObject("items", $hash));
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", $hash));
    }

    public function testStatementFailureRollsBackAndPropagatesTheOriginalException(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->method("beginTransaction")->willReturn(true);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $failure = new RuntimeException("Write failed.");
        $connection->expects(self::once())->method("executeStatement")->willThrowException($failure);
        $connection->expects(self::once())->method("rollback")->willReturn(true);

        try {
            (new Worm($connection, new IdentityMap()))->updateVersioned(new RecordModel("items"), ["id" => 1], 3);
            self::fail("The update should have failed.");
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
    }

    #[TestWith([0, VersionConflict::class])]
    #[TestWith([2, RuntimeException::class])]
    public function testOnlyZeroAffectedRowsIndicateAConflict(int $count, string $exceptionClass): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->method("beginTransaction")->willReturn(true);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $connection->expects(self::once())->method("executeStatement")->willReturn($count);
        $connection->expects(self::never())->method("fetchColumn");
        $connection->expects(self::once())->method("rollback")->willReturn(true);
        $worm = new Worm($connection, new IdentityMap());
        try {
            $worm->deleteVersioned(new RecordModel("items"), 1, 3);
            self::fail("The deletion should have failed.");
        } catch (RuntimeException $exception) {
            self::assertSame($exceptionClass, $exception::class);
        }
    }
}
