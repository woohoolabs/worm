<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Execution;

use NoDiscard;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Connection\UpdateRowCountMode;
use WoohooLabs\Larva\Driver\MySql\MySqlDriver;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Larva\Type\MySqlColumnValueNormalizer;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\RecordNotUpdated;
use WoohooLabs\Worm\Tests\TestDouble\DummyModel;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\Tests\TestDouble\TypedRecordModel;
use WoohooLabs\Worm\Worm;

final class ChangeTrackingTest extends TestCase
{
    public function testConnectionChoosesHowToReadCurrentRowsAfterAnAmbiguousUpdate(): void
    {
        $connection = self::createMock(ConnectionInterface::class);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $connection->method("getUpdateRowCountMode")->willReturn(UpdateRowCountMode::ChangedRows);
        $connection->expects(self::once())->method("executeStatement")->willReturn(0);
        $connection->expects(self::once())->method("fetchCurrentRows")->willReturnCallback(
            static function (SelectQueryBuilderInterface $query): array {
                self::assertSame([], $query->toQuery()->getLock());

                return [["id" => 1]];
            }
        );
        $map = new IdentityMap(trackChanges: true);
        $map->addIdentity("items", "1.");
        $map->invalidate("items");
        $persister = new Persister($connection, $map);
        $persister->save(new RecordModel("items"), ["id" => 1, "label" => "x"], null);
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "1."));
    }

    public function testZeroMatchesCannotBeReinterpretedByReadingALaterRow(): void
    {
        $connection = self::createMock(ConnectionInterface::class);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $connection->method("getUpdateRowCountMode")->willReturn(UpdateRowCountMode::MatchedRows);
        $connection->expects(self::once())->method("executeStatement")->willReturn(0);
        $connection->expects(self::never())->method("fetchCurrentRows");
        $connection->expects(self::never())->method("beginTransaction");
        $map = new IdentityMap(trackChanges: true);
        $map->addIdentity("items", "1.");
        $map->invalidate("items");
        $worm = new Worm($connection, $map);

        $this->expectException(RecordNotUpdated::class);
        $worm->save(new RecordModel("items"), ["id" => 1, "label" => "x"], null);
    }

    public function testUnchangedSaveReplacesTheObjectWithoutExecutingSql(): void
    {
        $model = new RecordModel("items");
        $connection = self::createMock(ConnectionInterface::class);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $connection->expects(self::once())->method("execute");
        $map = new IdentityMap(trackChanges: true);
        $persister = new Persister($connection, $map);
        $record = ["id" => 1, "label" => "x", "value" => null];
        $persister->save($model, $record, new stdClass());
        $replacement = new stdClass();
        $persister->save($model, $record, $replacement);
        $persister->save($model, $record, null);
        self::assertSame($replacement, $map->getObject("items", $model->getHash($record)));
    }

    public function testSaveCanBypassAnExistingSnapshotAndResumeWithAFreshOne(): void
    {
        $model = new RecordModel("items");
        $connection = self::createMock(ConnectionInterface::class);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $connection->expects(self::exactly(3))->method("execute");
        $map = new IdentityMap(trackChanges: true);
        $persister = new Persister($connection, $map);
        $record = ["id" => 1, "label" => "x"];
        $hash = $model->getHash($record);
        $persister->save($model, $record, null, trackChanges: false);
        self::assertSame($record, $map->getChangedColumns($model, $hash, $record));
        $persister->save($model, $record, null);
        self::assertSame([], $map->getChangedColumns($model, $hash, $record));
        $persister->save($model, $record, null, trackChanges: false);
        self::assertSame($record, $map->getChangedColumns($model, $hash, $record));
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", $hash));
    }

    public function testForgettingSnapshotsPreservesIdentitiesAndUnrelatedTables(): void
    {
        $map = new IdentityMap(trackChanges: true);
        $items = new RecordModel("items");
        $notes = new RecordModel("notes");
        $row = ["id" => 1, "name" => "a"];
        $hash = $items->getHash($row);
        $object = new stdClass();
        $map->addIdentity("items", $hash, $object);
        $map->rememberRecord("items", $hash, $row);
        $map->rememberRecord("notes", $hash, $row);
        $map->forgetSnapshots("items");
        self::assertSame($row, $map->getChangedColumns($items, $hash, $row));
        self::assertSame([], $map->getChangedColumns($notes, $hash, $row));
        $map->forgetSnapshots();
        self::assertSame($row, $map->getChangedColumns($notes, $hash, $row));
        self::assertSame($object, $map->getObject("items", $hash));
    }

    public function testFailedUpdateDoesNotHideTheRetryOrLoseOtherLoadedFields(): void
    {
        $model = new RecordModel("items");
        $connection = self::createMock(ConnectionInterface::class);
        $connection->method("getDriver")->willReturn(new MySqlDriver());
        $writes = 0;
        $connection->expects(self::exactly(3))->method("execute")->willReturnCallback(static function () use (&$writes): void {
            if (++$writes === 2) {
                throw new RuntimeException("Write failed.");
            }
        });
        $map = new IdentityMap(trackChanges: true);
        $persister = new Persister($connection, $map);
        $label = "original";
        $persister->save($model, ["id" => 1, "name" => &$label, "other" => "kept"], null);
        $label = "changed";
        try {
            $persister->save($model, ["id" => 1, "name" => $label], null);
            self::fail("A failed write must be reported.");
        } catch (RuntimeException $exception) {
            self::assertSame("Write failed.", $exception->getMessage());
        }
        $persister->save($model, ["id" => 1, "name" => $label], null);
        $persister->save($model, ["id" => 1, "name" => $label, "other" => "kept"], null);
    }

    public function testNullMissingAndDifferentTypesRemainDistinctAcrossCompositeIdentities(): void
    {
        $map = new IdentityMap(trackChanges: true);
        $model = new RecordModel("links", ["a", "b"]);
        $row = ["a" => 1, "b" => 23, "amount" => "0", "value" => null];
        $hash = $model->getHash($row);
        $map->rememberRecord("links", $hash, $row);
        $other = ["a" => 12, "b" => 3] + $row;
        $map->rememberRecord("links", $model->getHash($other), ["value" => 5] + $other);
        self::assertSame([], $map->getChangedColumns($model, $hash, $row));
        $changes = ["amount" => 0, "missing" => null];
        self::assertSame($changes, $map->getChangedColumns($model, $hash, $changes + $row));
        self::assertSame(["value" => null], $map->getChangedColumns($model, $model->getHash($other), $other));
        $map->removeIdentity("links", $hash);
        self::assertSame($row, $map->getChangedColumns($model, $hash, $row));
        $map->clear();
        self::assertSame($other, $map->getChangedColumns($model, $model->getHash($other), $other));
    }

    public function testColumnTypesOnlyAffectKnownColumnsOfTheDeclaringModel(): void
    {
        $model = new TypedRecordModel("items", ["active" => ColumnType::Boolean, "settings" => ColumnType::Json]);
        $map = new IdentityMap(trackChanges: true);
        $row = ["id" => 1, "version" => 1, "active" => 0, "settings" => '{"a": 1, "b": null}', "other" => 0];
        $hash = $model->getHash($row);
        $map->rememberRecord("items", $hash, $row);

        $same = ["active" => false, "settings" => '{"b":null,"a":1}'];
        self::assertSame([], $map->getChangedColumns($model, $hash, $same + $row));
        self::assertSame($same, $map->getChangedColumns(new RecordModel("items"), $hash, $same + $row));
        $update = ["version" => 2, "other" => false];
        self::assertSame($update, $map->getChangedColumns($model, $hash, $update + $same + $row, "version", 1));

        $changed = ["active" => true, "settings" => '{"a":2,"b":null}'];
        self::assertSame($changed, $map->getChangedColumns($model, $hash, $changed + $row));
        $map->rememberRecord("items", $hash, ["id" => 1]);
        self::assertSame($same, $map->getChangedColumns($model, $hash, $same));
    }

    public function testCustomModelsWithoutColumnTypesKeepStrictComparison(): void
    {
        $map = new IdentityMap(trackChanges: true);
        $model = new DummyModel();
        $map->rememberRecord($model->getTable(), "key", ["active" => 1]);
        self::assertSame(["active" => true], $map->getChangedColumns($model, "key", ["active" => true]));
    }

    public function testInvalidationKeepsUnknownRecordsDistinctFromNewRecords(): void
    {
        $map = new IdentityMap(trackChanges: true);
        $model = new RecordModel("items");
        $row = ["id" => 1, "label" => "original"];
        $map->addIdentity("items", "1.", new stdClass());
        $map->rememberRecord("items", "1.", $row);
        $map->addIdentity("other", "1.", new stdClass());
        $map->invalidate("items");
        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("items", "1."));
        self::assertSame(IdentityMap::STATE_NEW, $map->getState("items", "2."));
        self::assertNull($map->getObject("items", "1."));
        self::assertSame($row, $map->getChangedColumns($model, "1.", $row));
        self::assertTrue($map->hasObject("other", "1."));
        $map->invalidate();
        self::assertFalse($map->hasObject("other", "1."));
    }

    public function testInjectedComparisonPolicyAndNeverEquivalentOnlyAffectSuppliedFields(): void
    {
        $model = new TypedRecordModel("items", ["active" => ColumnType::Boolean, "touched" => ColumnType::NeverEquivalent]);
        $normalizer = new class extends MySqlColumnValueNormalizer {
            #[NoDiscard]
            #[Override]
            protected function normalizeBoolean(mixed $value): ?string
            {
                return $value === "t" ? "1" : parent::normalizeBoolean($value);
            }
        };
        $connection = self::createMock(ConnectionInterface::class);
        $connection->expects(self::once())->method("getColumnValueNormalizer")->willReturn($normalizer);
        $worm = Worm::create($connection, trackChanges: true);
        self::assertSame($connection, $worm->getConnection());
        $map = $worm->getIdentityMap();
        $row = ["id" => 1, "version" => 3, "active" => "t", "touched" => null];
        $map->rememberRecord("items", "1.", $row);
        self::assertSame([], $map->getChangedColumns($model, "1.", ["id" => 1]));
        self::assertSame(["touched" => null], $map->getChangedColumns($model, "1.", $row));
        $record = ["version" => 4, "active" => true] + $row;
        self::assertSame(["version" => 4, "touched" => null], $map->getChangedColumns($model, "1.", $record, "version", 3));
    }

    public function testFactoryKeepsSnapshotsLocalAndUsesStrictComparisonForUnmappedColumns(): void
    {
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method("getColumnValueNormalizer")->willReturn(new MySqlColumnValueNormalizer());
        $first = Worm::create($connection, trackChanges: true)->getIdentityMap();
        $second = Worm::create($connection, trackChanges: true)->getIdentityMap();
        $model = new RecordModel("items");
        $row = ["id" => 1, "quantity" => 5];
        $first->rememberRecord("items", "1.", $row);

        self::assertFalse(Worm::create($connection)->getIdentityMap()->tracksChanges());
        self::assertSame([], $first->getChangedColumns($model, "1.", $row));
        self::assertSame(["quantity" => "5"], $first->getChangedColumns($model, "1.", ["quantity" => "5"]));
        self::assertSame($row, $first->getChangedColumns($model, "1.", $row, trackChanges: false));
        self::assertSame($row, $second->getChangedColumns($model, "1.", $row));
        self::assertSame(ColumnType::Strict, $model->getColumnType("quantity"));
    }

    public function testOnlyMatchingVersionsMayOmitColumns(): void
    {
        $map = new IdentityMap(trackChanges: true);
        $model = new RecordModel("items");
        $row = ["id" => 1, "revision" => 7, "name" => "old"];
        $hash = $model->getHash($row);
        $map->rememberRecord("items", $hash, $row);
        $next = ["revision" => 8] + $row;
        self::assertSame(["revision" => 8], $map->getChangedColumns($model, $hash, $next, "revision", 7));
        $later = ["revision" => 9] + $row;
        self::assertSame($later, $map->getChangedColumns($model, $hash, $later, "revision", 8));
        $map->acceptUpdate("items", $hash, ["id" => 1, "revision" => 9], "revision", 8);
        self::assertSame(["name" => "old"], $map->getChangedColumns($model, $hash, $later));
    }
}
