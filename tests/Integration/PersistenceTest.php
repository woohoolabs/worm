<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Integration;

use InvalidArgumentException;
use LogicException;
use Override;
use Pdo\Mysql;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WoohooLabs\Larva\Connection\MySqlPdoConnection;
use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;
use WoohooLabs\Worm\Query\ConditionBuilder;
use WoohooLabs\Worm\RecordNotUpdated;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\Tests\TestDouble\TypedRecordModel;
use WoohooLabs\Worm\VersionConflict;
use WoohooLabs\Worm\Worm;

use function array_column;
use function array_slice;
use function bin2hex;
use function count;
use function getenv;
use function ltrim;
use function random_bytes;
use function str_starts_with;

final class PersistenceTest extends TestCase
{
    private MySqlPdoConnection $connection;
    private Worm $worm;
    private RecordModel $parent;
    private RecordModel $item;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = $this->createConnection();
        $this->worm = new Worm($this->connection, new IdentityMap());
        $this->parent = new RecordModel("parents");
        $this->item = new RecordModel("items");
        $this->connection->execute("CREATE TEMPORARY TABLE parents (id INT PRIMARY KEY) ENGINE=InnoDB");
        $this->connection->execute("CREATE TEMPORARY TABLE items (id INT PRIMARY KEY, parent_id INT) ENGINE=InnoDB");
        $this->connection->execute("CREATE TEMPORARY TABLE notes LIKE items");
        $this->connection->execute("INSERT INTO parents VALUES (1), (2)");
        $this->connection->execute("INSERT INTO items VALUES (10, 1), (20, 2)");
        $this->connection->execute("INSERT INTO notes VALUES (20, 1)");
    }

    private function createConnection(bool $foundRows = false): MySqlPdoConnection
    {
        $host = getenv("MYSQL_TEST_HOST");
        if ($host === false) {
            self::markTestSkipped("Set MYSQL_TEST_HOST to run the MySQL integration tests.");
        }

        $port = getenv("MYSQL_TEST_PORT");

        return new MySqlPdoConnection(
            $host,
            $port === false ? 3306 : (int) $port,
            "probe",
            "root",
            (string) getenv("MYSQL_TEST_PASSWORD"),
            options: [Mysql::ATTR_FOUND_ROWS => $foundRows],
            isLogging: true
        );
    }

    public function testUnitOfWorkRollsBackEarlierWritesAndRestoresRelationships(): void
    {
        $parent = $this->worm
            ->query($this->parent)
            ->withRelationships(["items"])
            ->fetchById(1);
        $map = $this->worm->getIdentityMap();
        $before = $map->getMap();
        $work = $this->worm->newUnitOfWork();
        $work->saveRelatedEntities($this->parent, "items", $parent, [["id" => 11]]);
        $work->save($this->parent, ["id" => 2]); // Existing row outside this identity map.

        try {
            $work->flush();
            self::fail("The duplicate primary key must fail.");
        } catch (RuntimeException $exception) {
            self::assertStringContainsString("Duplicate entry", $exception->getMessage());
        }

        self::assertSame([10, 20], array_column($this->connection->fetchAll("SELECT id FROM items ORDER BY id"), "id"));
        self::assertSame($before, $map->getMap());
    }

    public function testSavingAnUnchangedListPreservesRowsOfAnotherParent(): void
    {
        $row = $this->worm
            ->query($this->parent)
            ->withRelationships(["items", "notes"])
            ->fetchById(1);
        $item = $this->worm
            ->query($this->item)
            ->fetchById(20);
        self::assertNotSame([], $item);
        self::assertArrayHasKey("items", $row);
        $this->worm->saveRelatedEntities($this->parent, "items", $row, relatedRecords: $row["items"], relatedEntities: []);

        foreach ($this->connection->getLog() as $entry) {
            self::assertFalse(str_starts_with(ltrim($entry["sql"]), "DELETE"));
        }
        self::assertSame([10, 20], array_column($this->connection->fetchAll("SELECT id FROM items ORDER BY id"), "id"));
    }

    public function testReparentingAnExistingItemPreservesItWhenTheOldListIsSaved(): void
    {
        $old = $this->worm
            ->query($this->parent)
            ->withRelationships(["items"])
            ->fetchById(2);
        $this->worm->saveRelatedEntity($this->parent, "items", ["id" => 1], ["id" => 20, "parent_id" => 1], null);
        $this->worm->saveRelatedEntities($this->parent, "items", $old, [], []);

        self::assertSame(1, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 20"));
        self::assertSame(
            [],
            $this->worm
                ->getIdentityMap()
                ->getRelatedIds("parents", "2.", "items")
        );
    }

    public function testRemovedLinkCanBeInsertedAgain(): void
    {
        $parent = $this->worm
            ->query($this->parent)
            ->withRelationships(["items"])
            ->fetchById(1);
        $this->worm->saveRelatedEntities($this->parent, "items", $parent, [], []);
        self::assertSame(
            [],
            $this->worm
                ->getIdentityMap()
                ->getRelatedIds("parents", "1.", "items")
        );
        self::assertArrayHasKey("items", $parent);
        $this->worm->saveRelatedEntities($this->parent, "items", $parent, $parent["items"], []);
        self::assertSame(1, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
    }

    public function testCascadeInvalidatesChildAndRemovesParentLink(): void
    {
        // MySQL supports foreign keys on ordinary InnoDB tables. Give each test run its own pair.
        $suffix = bin2hex(random_bytes(8));
        $parents = "worm_parents_" . $suffix;
        $items = "worm_items_" . $suffix;
        $parent = new class ($parents, $items) extends RecordModel {
            public function __construct(
                string $table,
                private readonly string $items
            ) {
                parent::__construct($table);
            }

            #[Override]
            protected function getRelationships(): array
            {
                return [
                    "items" => fn (): RelationshipInterface => $this
                        ->hasMany(new RecordModel($this->items), "parent_id", "id", true)
                        ->toRelationship(),
                ];
            }
        };
        $this->connection->execute("CREATE TABLE $parents (id INT PRIMARY KEY) ENGINE=InnoDB");
        try {
            $this->connection->execute(
                "CREATE TABLE $items (id INT PRIMARY KEY, parent_id INT, " .
                "FOREIGN KEY (parent_id) REFERENCES $parents (id) ON DELETE CASCADE) ENGINE=InnoDB"
            );
            $this->connection->execute("INSERT INTO $parents VALUES (1), (2)");
            $this->connection->execute("INSERT INTO $items VALUES (10, 1), (20, 2)");
            $rows = $this->worm
                ->query($parent)
                ->withRelationships(["items"])
                ->fetchAll();
            self::assertCount(2, $rows);
            $this->worm->delete($parent, 1);

            $map = $this->worm->getIdentityMap();
            self::assertSame([["id" => 20]], $this->connection->fetchAll("SELECT id FROM $items"));
            self::assertSame(IdentityMap::STATE_DELETED, $map->getState($items, "10."));
            self::assertSame(IdentityMap::STATE_MANAGED, $map->getState($items, "20."));
            self::assertSame([], $map->getRelatedIds($parents, "1.", "items"));
            self::assertSame(["20." => 20], $map->getRelatedIds($parents, "2.", "items"));
        } finally {
            $this->connection->execute("DROP TABLE IF EXISTS $items");
            $this->connection->execute("DROP TABLE $parents");
        }
    }

    public function testRollbackRestoresTheMapAndAllowsRetry(): void
    {
        $row = ["id" => 30, "parent_id" => 1];
        try {
            $this->worm->transaction(function () use ($row): void {
                $this->worm->saveRelatedEntity($this->parent, "items", ["id" => 1], $row, null);
                throw new RuntimeException("abort");
            });
            self::fail("Expected rollback.");
        } catch (RuntimeException $exception) {
            self::assertSame("abort", $exception->getMessage());
        }

        self::assertFalse(
            $this->worm
                ->getIdentityMap()
                ->hasIdentity("items", "30.")
        );
        self::assertSame(
            [],
            $this->worm
                ->getIdentityMap()
                ->getRelatedIds("parents", "1.", "items")
        );
        $this->worm->save($this->item, $row, null);
        self::assertSame(1, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 30"));
    }

    public function testRejectingANestedTransactionKeepsTheOuterTransactionOpen(): void
    {
        $this->worm->beginTransaction();
        try {
            $this->worm->transaction(static fn (): null => null);
            self::fail("Nested transactions must be rejected.");
        } catch (LogicException) {
            self::assertTrue(
                $this->connection
                    ->getPdo()
                    ->inTransaction()
            );
        } finally {
            $this->worm->rollback();
        }
    }

    public function testManualRollbackRestoresAnExistingRelationship(): void
    {
        $row = $this->worm
            ->query($this->parent)
            ->withRelationships(["items"])
            ->fetchById(1);
        $map = $this->worm->getIdentityMap();
        $before = $map->getMap();
        $this->worm->beginTransaction();
        $this->worm->saveRelatedEntities($this->parent, "items", $row, [], []);
        self::assertSame(IdentityMap::STATE_DELETED, $map->getState("items", "10."));
        $this->worm->rollback();
        self::assertSame($before, $map->getMap());
        self::assertSame(1, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
    }

    public function testDuplicateKeyNoOpPreservesExistingRowsAndInsertsNewRowsInOneBatch(): void
    {
        $map = $this->worm->getIdentityMap();
        $map->addIdentity("items", "10.");
        $this->worm->queryInsert($this->item)
            ->multipleFields([["id" => 10, "parent_id" => 2], ["id" => 30, "parent_id" => 1]])
            ->onDuplicateKeyUpdateExpression("id", "id")
            ->execute();

        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("items", "10."));
        self::assertSame([
            ["id" => 10, "parent_id" => 1],
            ["id" => 30, "parent_id" => 1],
        ], $this->connection->fetchAll("SELECT * FROM items WHERE id IN (10, 30) ORDER BY id"));
    }

    public function testOnlySuccessfulWritesInvalidateTrackedIdentities(): void
    {
        $map = $this->worm->getIdentityMap();
        $map->addIdentity("items", "10.");
        $duplicate = $this->worm->queryInsert($this->item)->fields(["id" => 10, "parent_id" => 1]);
        self::assertFalse($duplicate->tryExecute());
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "10."));
        try {
            $duplicate->execute();
            self::fail("A duplicate write must throw.");
        } catch (PDOException) {
            self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "10."));
        }

        $update = $this->worm->queryUpdate($this->item)->setFields(["id" => 20]);
        self::assertFalse($update->tryExecuteById(10));
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "10."));
        self::assertTrue($this->worm->queryDelete($this->item)->tryExecuteById(20));
        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("items", "10."));

        $map->addIdentity("items", "10.");
        self::assertSame(1, $this->worm->queryDelete($this->item)->executeStatement());
        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("items", "10."));
        self::assertSame(0, $this->worm->queryDelete($this->item)->executeStatement());
    }

    public function testUpdateAndDeleteByIdCanBeReused(): void
    {
        $update = $this->worm
            ->queryUpdate($this->item)
            ->setFields(["parent_id" => null]);
        $update->executeById(10);
        $update->executeById(20);
        self::assertSame(2, $this->connection->fetchColumn("SELECT COUNT(*) FROM items WHERE parent_id IS NULL"));
        $delete = $this->worm->queryDelete($this->item);
        $delete->executeById(10);
        $delete->executeById(20);
        self::assertSame(0, $this->connection->fetchColumn("SELECT COUNT(*) FROM items"));
    }

    public function testCountingAndFindingDoNotChangeTheQuery(): void
    {
        $query = $this->worm
            ->query($this->item)
            ->selectColumn("id")
            ->orderBy("id");
        self::assertSame(2, $query->fetchCount());
        self::assertSame(["id" => 20], $query->fetchById(20));
        self::assertSame([["id" => 10], ["id" => 20]], $query->fetchAll());
    }

    public function testCountingDistinctGroupsAndNonNullValuesRespectsPagination(): void
    {
        $this->connection->execute("INSERT INTO items VALUES (11, 1), (12, NULL)");
        $query = $this->worm
            ->query($this->item)
            ->selectColumn("parent_id")
            ->distinct();
        self::assertSame(3, $query->fetchCount());
        self::assertSame(2, $query->fetchCount("parent_id"));
        $query
            ->groupBy("parent_id")
            ->orderBy("parent_id")
            ->limit(1)
            ->offset(1);
        self::assertSame(1, $query->fetchCount());
        self::assertSame([["parent_id" => 1]], $query->fetchAll());
    }

    public function testRelatedLimitAppliesPerParent(): void
    {
        $this->connection->execute("INSERT INTO items VALUES (11, 1)");
        $rows = $this->worm
            ->query($this->parent)
            ->withRelationships(["first"])
            ->orderBy("id")
            ->fetchAll();
        self::assertSame([
            ["id" => 1, "first" => [["id" => 10, "parent_id" => 1]]],
            ["id" => 2, "first" => [["id" => 20, "parent_id" => 2]]],
        ], $rows);
    }

    public function testFilteredRelationshipCanBeLoadedForSuccessiveParents(): void
    {
        $query = $this->worm
            ->query($this->parent)
            ->withRelationships(["filtered"]);
        self::assertSame(["id" => 1, "filtered" => [["id" => 10, "parent_id" => 1]]], $query->fetchById(1));
        self::assertSame(["id" => 2, "filtered" => [["id" => 20, "parent_id" => 2]]], $query->fetchById(2));
    }

    public function testThroughRelationshipKeepsTargetIdsAndCorrelatesHas(): void
    {
        $this->connection->execute("CREATE TEMPORARY TABLE links (id INT PRIMARY KEY, owner INT, item INT)");
        $this->connection->execute("INSERT INTO links VALUES (99, 1, 20)");
        $rows = $this->worm
            ->query($this->parent)
            ->withRelationships(["linked"])
            ->where(
                ConditionBuilder::create($this->parent)
                    ->has(
                        "linked",
                        ConditionBuilder::create()
                            ->columnToValue("id", "=", 20, "items")
                    )
            )
            ->fetchAll();

        self::assertSame([["id" => 1, "linked" => [["id" => 20, "parent_id" => 2]]]], $rows);
    }

    public function testDeletingAndReusingAChildIdCannotDeleteTheNewOwnersRow(): void
    {
        $parent = $this->worm
            ->query($this->parent)
            ->withRelationships(["items", "first"])
            ->fetchById(1);
        $this->worm->delete($this->item, 10);
        $this->worm->saveRelatedEntity($this->parent, "items", ["id" => 2], ["id" => 10, "parent_id" => 2], null);
        $this->worm->saveRelatedEntities($this->parent, "first", $parent, [], []);

        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
    }

    public function testDirectSaveInvalidatesEveryOwnedAliasOfTheOldParent(): void
    {
        $parent = $this->worm
            ->query($this->parent)
            ->withRelationships(["items", "first"])
            ->fetchById(1);
        $this->worm->save($this->item, ["id" => 10, "parent_id" => 2], null);
        $this->worm->saveRelatedEntities($this->parent, "first", $parent, [], []);
        $this->worm->saveRelatedEntities($this->parent, "items", $parent, [], []);
        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
    }

    public function testCollectionCanBindTheOwnerAsPartOfACompositeChildKey(): void
    {
        $this->connection->execute("CREATE TEMPORARY TABLE members (parent_id INT, id INT, PRIMARY KEY (parent_id, id))");
        $this->worm->saveRelatedEntities($this->parent, "members", ["id" => 1], [["id" => 7]], []);
        $this->worm->saveRelatedEntities($this->parent, "members", ["id" => 1], [["id" => 7]], []);
        self::assertSame([["parent_id" => 1, "id" => 7]], $this->connection->fetchAll("SELECT * FROM members"));
    }

    public function testReplacingAStaleCollectionDoesNotDeleteAChildMovedInTheDatabase(): void
    {
        $parent = $this->worm
            ->query($this->parent)
            ->withRelationships(["items"])
            ->fetchById(1);
        $this->worm->getIdentityMap()->setObject("items", "10.", (object) ["parent_id" => 1]);
        $this->connection->execute("UPDATE items SET parent_id = 2 WHERE id = 10");

        $this->worm->saveRelatedEntities($this->parent, "items", $parent, [], []);
        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
        $map = $this->worm->getIdentityMap();
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "10."));
        self::assertNull($map->getObject("items", "10."));
        self::assertSame([], $map->getRelatedIds("parents", "1.", "items"));
    }

    public function testInvalidSecondRecordRollsBackTheFirstRecordAndTheMap(): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->worm->saveRelatedEntities($this->parent, "items", ["id" => 1], [["id" => 11], ["id" => 12, "parent_id" => 2]], []);
        } finally {
            self::assertSame(0, $this->connection->fetchColumn("SELECT COUNT(*) FROM items WHERE id IN (11, 12)"));
            self::assertSame(
                [],
                $this->worm
                    ->getIdentityMap()
                    ->getMap()
            );
        }
    }

    public function testTwoEditorsCannotReplaceOrDeleteTheSameVersion(): void
    {
        $this->connection->execute("ALTER TABLE items ADD version INT NOT NULL DEFAULT 1");
        $other = new Worm($this->connection, new IdentityMap());
        $original = $other->query($this->item)->fetchById(10);
        self::assertArrayHasKey("version", $original);
        $this->worm->updateVersioned($this->item, ["id" => 10, "parent_id" => 2], 1);

        foreach (["update", "delete"] as $operation) {
            try {
                if ($operation === "update") {
                    $other->updateVersioned($this->item, ["id" => 10, "parent_id" => 1], $original["version"]);
                } else {
                    $other->deleteVersioned($this->item, 10, $original["version"]);
                }
                self::fail("A stale write must fail.");
            } catch (VersionConflict $exception) {
                self::assertSame("items", $exception->table);
                self::assertSame(1, $exception->expectedVersion);
            }
        }
        self::assertSame(2, $this->connection->fetchColumn("SELECT version FROM items WHERE id = 10"));
        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
        $other->deleteVersioned($this->item, 10, 2);
        self::assertSame(0, $this->connection->fetchColumn("SELECT COUNT(*) FROM items WHERE id = 10"));

        $this->expectException(VersionConflict::class);
        $this->worm->updateVersioned($this->item, ["id" => 10], 2);
    }

    public function testAStaleParentRollsBackTheWholeUnitAndRestoresTheIdentityMap(): void
    {
        $this->connection->execute("ALTER TABLE parents ADD version INT NOT NULL DEFAULT 2");
        $record = $this->worm->query($this->parent)->withRelationships(["items"])->fetchById(1);
        $before = $this->worm->getIdentityMap()->getMap();
        $work = $this->worm->newUnitOfWork();
        $work->deleteVersioned($this->parent, 2, 2);
        $work->updateVersioned($this->parent, ["id" => 1], 1);
        $work->saveRelatedEntities($this->parent, "items", $record, []);
        try {
            $work->flush();
            self::fail("The stale parent must abort flush.");
        } catch (VersionConflict) {
            self::assertSame($before, $this->worm->getIdentityMap()->getMap());
            self::assertSame(2, $this->connection->fetchColumn("SELECT COUNT(*) FROM parents"));
            self::assertSame(2, $this->connection->fetchColumn("SELECT COUNT(*) FROM items"));
        }
    }

    public function testCompositeKeysAndCustomVersionsApplyToOneRow(): void
    {
        $this->connection->execute("CREATE TEMPORARY TABLE scores (team INT, member_id INT, revision INT, PRIMARY KEY (team, member_id)) ENGINE=InnoDB");
        $this->connection->execute("INSERT INTO scores VALUES (1, 1, 0), (1, 2, 0), (2, 1, 0)");
        $model = new RecordModel("scores", ["team", "member_id"]);
        $id = ["team" => 1, "member_id" => 1];
        $work = $this->worm->newUnitOfWork();
        $work->updateVersioned($model, $id + ["revision" => 1], 0, "revision");
        $work->flush();
        self::assertSame([1, 0, 0], array_column($this->connection->fetchAll("SELECT revision FROM scores ORDER BY team, member_id"), "revision"));
        $this->worm->deleteVersioned($model, $id, 1, "revision");
        self::assertSame(2, $this->connection->fetchColumn("SELECT COUNT(*) FROM scores"));
    }

    public function testTrackingWritesOnlyChangedColumnsAndSkipsTheSecondSave(): void
    {
        $this->connection->execute("ALTER TABLE items ADD label VARCHAR(50)");
        $worm = Worm::create($this->connection, trackChanges: true);
        $row = $worm->query($this->item)->fetchById(10);
        $worm->save($this->item, $row, null);
        self::assertSame([], $this->updates());
        // Simulate an independent update of a different field since this row was read.
        $this->connection->execute("UPDATE items SET parent_id = 2 WHERE id = 10");
        $row["label"] = "new";
        $worm->save($this->item, $row, null);
        $worm->save($this->item, $row, null);
        $updates = $this->updates();
        self::assertCount(2, $updates);
        self::assertStringContainsString("label", $updates[1]);
        self::assertStringNotContainsString("parent_id", $updates[1]);
        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
        self::assertSame("new", $this->connection->fetchColumn("SELECT label FROM items WHERE id = 10"));

        self::assertNotSame([], $this->worm->query($this->item)->fetchById(10));
        $this->worm->save($this->item, $row, null);
        self::assertCount(3, $this->updates(), "Tracking is opt-in.");
    }

    public function testBooleanAndJsonRoundTripWithoutHidingRealChanges(): void
    {
        $this->connection->execute("CREATE TEMPORARY TABLE settings (id INT PRIMARY KEY, version INT, active BOOLEAN, options JSON)");
        $this->connection->execute("INSERT INTO settings VALUES (1, 1, 0, ?)", ['{"name":"Küszöb","x":1}']);
        $model = new TypedRecordModel("settings", ["active" => ColumnType::Boolean, "options" => ColumnType::Json]);
        $worm = Worm::create($this->connection, trackChanges: true);
        $row = $worm->query($model)->fetchById(1);
        $row["active"] = false;
        $row["options"] = '{"x":1,"name":"K\u00fcsz\u00f6b"}';
        $worm->save($model, $row, null);
        self::assertSame([], $this->updates());

        $row["version"] = 2;
        $worm->updateVersioned($model, $row, 1);
        $updates = $this->updates();
        self::assertCount(1, $updates);
        self::assertStringContainsString("version", $updates[0]);
        self::assertStringNotContainsString("active", $updates[0]);
        self::assertStringNotContainsString("options", $updates[0]);

        $row["active"] = true;
        $row["options"] = '{"x":2}';
        $worm->save($model, $row, null);
        self::assertCount(2, $this->updates());
        self::assertSame(1, $this->connection->fetchColumn("SELECT active FROM settings"));
        self::assertSame("2", $this->connection->fetchColumn("SELECT options->>'$.x' FROM settings"));
    }

    public function testConnectionNormalizerSkipsEquivalentValuesAndAlwaysWritesExplicitTouch(): void
    {
        $this->connection->execute(
            "CREATE TEMPORARY TABLE measurements (
                id INT PRIMARY KEY, version INT, amount DECIMAL(30, 12), recorded DATETIME(6), elapsed TIME(6), config JSON, touched INT
            )"
        );
        $this->connection->execute(
            "INSERT INTO measurements VALUES (1, 1, '123456789012345.5', '2026-03-01 10:00:00', '-36:02:03.5', ?, NULL)",
            ['{"label":"pace","v":1.25}']
        );
        $model = new TypedRecordModel("measurements", [
            "amount" => ColumnType::Decimal,
            "recorded" => ColumnType::DateTime,
            "elapsed" => ColumnType::Time,
            "config" => ColumnType::Json,
            "touched" => ColumnType::NeverEquivalent,
        ]);
        $worm = Worm::create($this->connection, trackChanges: true);
        self::assertNotSame([], $worm->query($model)->fetchById(1));
        $record = [
            "id" => 1,
            "amount" => "123456789012345.5",
            "recorded" => "2026-03-01 10:00:00",
            "elapsed" => "-36:02:03.5",
            "config" => '{"label":"pace","v":1.25}',
        ];
        $worm->save($model, $record, null);
        self::assertSame([], $this->updates());
        $worm->updateVersioned($model, $record + ["touched" => null], 1);
        $updates = $this->updates();
        self::assertCount(1, $updates);
        self::assertStringContainsString("touched", $updates[0]);
        foreach (["amount", "recorded", "elapsed", "config"] as $column) {
            self::assertStringNotContainsString($column, $updates[0]);
        }
        $record["amount"] = "123456789012345.500000000001";
        $worm->save($model, $record, null);
        self::assertSame($record["amount"], $this->connection->fetchColumn("SELECT amount FROM measurements WHERE id = 1"));
    }

    public function testOwnedCollectionMixesUnchangedEditedInsertedAndRemovedChildren(): void
    {
        $this->connection->execute("ALTER TABLE items ADD label VARCHAR(50)");
        $this->connection->execute("INSERT INTO items VALUES (11, 1, 'old'), (12, 1, 'remove')");
        $worm = Worm::create($this->connection, trackChanges: true);
        $parent = $worm->query($this->parent)->withRelationships(["items"])->fetchById(1);
        $rows = [["id" => 10, "label" => null], ["id" => 11, "label" => "edited"], ["id" => 13, "label" => "added"]];
        $work = $worm->newUnitOfWork();
        $work->save($this->parent, ["id" => 1]);
        $work->saveRelatedEntities($this->parent, "items", $parent, $rows);
        $work->flush();

        $updates = $this->updates();
        self::assertCount(1, $updates);
        self::assertStringNotContainsString("parent_id", $updates[0]);
        self::assertSame([
            ["id" => 10, "label" => null],
            ["id" => 11, "label" => "edited"],
            ["id" => 13, "label" => "added"],
        ], $this->connection->fetchAll("SELECT id, label FROM items WHERE parent_id = 1 ORDER BY id"));
        $worm->saveRelatedEntities($this->parent, "items", $parent, $rows, []);
        self::assertCount(1, $this->updates());
    }

    public function testUntrackedProjectionDiscardsAnExistingSnapshot(): void
    {
        $worm = Worm::create($this->connection, trackChanges: true);
        $row = $worm->query($this->item)->fetchById(10);
        self::assertNotSame([], $worm->query($this->item)->withoutChangeTracking()->selectColumn("id")->selectExpression("42", "computed")->fetchById(10));

        $worm->save($this->item, $row, null);
        self::assertCount(1, $this->updates());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testHydratingOldRowsCannotConfirmAnInvalidatedIdentity(bool $throughParent): void
    {
        $worm = Worm::create($this->connection, trackChanges: true);
        $parent = $worm->query($this->parent)->withRelationships(["items"])->fetchById(1);
        self::assertArrayHasKey("items", $parent);
        $item = $parent["items"][0];
        $worm->queryDelete($this->item)->executeById(10);

        $object = $worm->getIdentityMap()->createObject(
            $throughParent ? $this->parent : $this->item,
            $throughParent ? $parent : $item,
            static fn () => (object) $item
        );
        self::assertEquals((object) $item, $object);

        $this->expectException(RecordNotUpdated::class);
        $worm->save($this->item, $item, null);
    }

    public function testReloadingARelationshipRestoresTheManagedChild(): void
    {
        $worm = Worm::create($this->connection, trackChanges: true);
        self::assertNotSame([], $worm->query($this->parent)->withRelationships(["items"])->fetchById(1));
        $worm->getIdentityMap()->invalidate("items");
        $parent = $worm->query($this->parent)->withRelationships(["items"])->fetchById(1);

        self::assertArrayHasKey("items", $parent);
        self::assertSame(IdentityMap::STATE_MANAGED, $worm->getIdentityMap()->getState("items", "10."));
        $worm->save($this->item, $parent["items"][0], null);
        self::assertSame([], $this->updates());
    }

    public function testUntrackedReadDropsOnlyTheFetchedRowsIncludingRelatedRows(): void
    {
        $worm = Worm::create($this->connection, trackChanges: true);
        $map = $worm->getIdentityMap();
        self::assertCount(2, $worm->query($this->parent)->withRelationships(["items"])->fetchAll());
        $other = ["id" => 20, "parent_id" => 2];
        $parent = $worm->query($this->parent)->withoutChangeTracking()->withRelationships(["items"])->fetchById(1);
        self::assertArrayHasKey("items", $parent);
        $item = $parent["items"][0];
        unset($parent["items"]);
        self::assertSame($parent, $map->getChangedColumns($this->parent, $this->parent->getHash($parent), $parent));
        self::assertSame($item, $map->getChangedColumns($this->item, $this->item->getHash($item), $item));
        self::assertSame([], $map->getChangedColumns($this->item, $this->item->getHash($other), $other));
        $worm->save($this->item, $item, null);
        $worm->save($this->item, $item, null);
        $worm->save($this->item, $item, null, trackChanges: false);
        self::assertCount(2, $this->updates());
    }

    public function testDisablingTrackingOnQueuedWritesPreservesVersionChecksAndUpdatesAllSuppliedColumns(): void
    {
        $this->connection->execute("ALTER TABLE parents ADD version INT NOT NULL DEFAULT 1, ADD label VARCHAR(32)");
        $this->connection->execute("ALTER TABLE items ADD label VARCHAR(32)");
        $worm = Worm::create($this->connection, trackChanges: true);
        $map = $worm->getIdentityMap();
        $parent = $worm->query($this->parent)->withRelationships(["items"])->fetchById(1);
        self::assertArrayHasKey("items", $parent);
        $row = ["id" => 1, "label" => null];
        $work = $worm->newUnitOfWork();
        $work->updateVersioned($this->parent, $row, 1, trackChanges: false);
        $work->saveRelatedEntities($this->parent, "items", $parent, $parent["items"], trackChanges: false);
        $work->flush();

        $updates = $this->updates();
        self::assertCount(2, $updates);
        self::assertStringContainsString("version", $updates[0]);
        self::assertStringContainsString("label", $updates[0]);
        self::assertStringContainsString("label", $updates[1]);
        self::assertSame(2, $this->connection->fetchColumn("SELECT version FROM parents WHERE id = 1"));
        self::assertSame($row, $map->getChangedColumns($this->parent, $this->parent->getHash($row), $row));
        $item = $parent["items"][0];
        self::assertSame($item, $map->getChangedColumns($this->item, $this->item->getHash($item), $item));

        $this->expectException(VersionConflict::class);
        $worm->updateVersioned($this->parent, $row, 1, trackChanges: false);
    }

    public function testChildOnlyEditStillChecksTheRootAndRollsBackOnConflict(): void
    {
        $this->connection->execute("ALTER TABLE parents ADD version INT NOT NULL DEFAULT 1, ADD label VARCHAR(32)");
        $this->connection->execute("ALTER TABLE items ADD label VARCHAR(32)");
        $worm = Worm::create($this->connection, trackChanges: true);
        $parent = $worm->query($this->parent)->withRelationships(["items"])->fetchById(1);
        $work = $worm->newUnitOfWork();
        $work->updateVersioned($this->parent, ["id" => 1, "label" => null], 1);
        $work->saveRelatedEntities($this->parent, "items", $parent, [["id" => 10, "label" => "one"]]);
        $work->flush();
        $updates = $this->updates();
        self::assertCount(2, $updates);
        self::assertStringContainsString("version", $updates[0]);
        self::assertStringNotContainsString("label", $updates[0]);
        self::assertSame(2, $this->connection->fetchColumn("SELECT version FROM parents WHERE id = 1"));

        // An earlier change during a failed flush must not become the baseline for the retry.
        $stale = $worm->newUnitOfWork();
        $stale->save($this->item, ["id" => 10, "label" => "two"]);
        $stale->updateVersioned($this->parent, ["id" => 1, "label" => null], 1);
        try {
            $stale->flush();
            self::fail("A stale version must still fail.");
        } catch (VersionConflict) {
            self::assertSame("one", $this->connection->fetchColumn("SELECT label FROM items WHERE id = 10"));
        }
        $worm->save($this->item, ["id" => 10, "label" => "two"], null);
        self::assertSame("two", $this->connection->fetchColumn("SELECT label FROM items WHERE id = 10"));
    }

    public function testCustomSqlInvalidatesOnlyTheDeclaredTablesBeforeTheNextQueuedSave(): void
    {
        $worm = Worm::create($this->connection, trackChanges: true);
        $map = $worm->getIdentityMap();
        $item = $worm->query($this->item)->fetchById(10);
        $notes = new RecordModel("notes");
        $note = $worm->query($notes)->fetchById(20);
        $change = static function (Worm $worm): void {
            $worm->getConnection()->execute("UPDATE items SET parent_id = 2 WHERE id = 10");
        };

        $work = $worm->newUnitOfWork();
        $work->enqueue($change, affectedTables: ["items"]);
        $work->save($this->item, $item);
        $work->save($notes, $note);
        $work->flush();
        self::assertCount(2, $this->updates());
        self::assertSame(1, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "10."));

        $work = $worm->newUnitOfWork();
        $work->enqueue($change);
        $work->save($this->item, $item);
        $work->flush();
        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("notes", "20."));
        self::assertSame(1, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testInvalidatedUpdatesOnlyCheckExistenceWhenRowCountsAreAmbiguous(bool $foundRows): void
    {
        $connection = $this->createConnection($foundRows);
        $connection->execute("CREATE TEMPORARY TABLE names (id INT PRIMARY KEY, label VARCHAR(32)) ENGINE=InnoDB");
        $connection->execute("INSERT INTO names VALUES (1, 'same')");
        $model = new RecordModel("names");
        $worm = Worm::create($connection, trackChanges: true);
        $map = $worm->getIdentityMap();
        $row = $worm->query($model)->fetchById(1);

        $map->invalidate("names");
        $start = count($connection->getLog());
        $worm->save($model, $row, null);
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("names", "1."));
        $this->assertUpdateQueries($connection, $start, $foundRows, "COMMIT");

        $connection->execute("DELETE FROM names WHERE id = 1");
        $map->invalidate("names");
        $start = count($connection->getLog());
        try {
            $worm->save($model, $row, null);
            self::fail("A deleted row cannot be treated as an unchanged row.");
        } catch (RecordNotUpdated $exception) {
            self::assertSame("names", $exception->table);
        }
        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("names", "1."));
        $this->assertUpdateQueries($connection, $start, $foundRows, "ROLLBACK");
    }

    private function assertUpdateQueries(MySqlPdoConnection $connection, int $start, bool $foundRows, string $end): void
    {
        $queries = array_column(array_slice($connection->getLog(), $start), "sql");
        if ($foundRows === true) {
            self::assertCount(1, $queries);
            self::assertStringStartsWith("UPDATE", ltrim($queries[0]));

            return;
        }

        self::assertCount(4, $queries);
        self::assertSame("BEGIN", $queries[0]);
        self::assertStringStartsWith("UPDATE", ltrim($queries[1]));
        self::assertStringStartsWith("SELECT", ltrim($queries[2]));
        self::assertStringContainsString("LOCK IN SHARE MODE", $queries[2]);
        self::assertSame($end, $queries[3]);
    }

    public function testUnknownRowIsCheckedAgainstTheCurrentStateEvenInsideARepeatableReadTransaction(): void
    {
        $other = $this->createConnection();
        $table = "worm_check_" . bin2hex(random_bytes(8));
        $model = new RecordModel($table);
        $worm = Worm::create($this->connection, trackChanges: true);
        $this->connection->execute("CREATE TABLE $table (id INT PRIMARY KEY, label VARCHAR(32)) ENGINE=InnoDB");
        try {
            $this->connection->execute("INSERT INTO $table VALUES (1, 'initial')");
            $this->connection->execute("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ");
            $worm->beginTransaction();
            try {
                $row = $worm->query($model)->fetchById(1);
                $other->execute("DELETE FROM $table WHERE id = 1");
                $worm->getIdentityMap()->invalidate($table);
                self::assertSame(1, $this->connection->fetchColumn("SELECT COUNT(*) FROM $table"));
                self::assertSame(0, $other->fetchColumn("SELECT COUNT(*) FROM $table"));
                try {
                    $worm->save($model, $row, null);
                    self::fail("A snapshot read would have reported a deleted row as present.");
                } catch (RecordNotUpdated $exception) {
                    self::assertSame($table, $exception->table);
                }
            } finally {
                $worm->rollback();
            }
        } finally {
            $this->connection->execute("DROP TABLE $table");
        }
    }

    public function testInsertsWithGeneratedKeysKeepOtherSnapshotsAndCanBeReloaded(): void
    {
        $this->connection->execute("CREATE TEMPORARY TABLE generated_items (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(32))");
        $this->connection->execute("INSERT INTO generated_items (label) VALUES ('old')");
        $model = new RecordModel("generated_items");
        $worm = Worm::create($this->connection, trackChanges: true);
        $known = $worm->query($model)->fetchById(1);
        $worm->save($model, ["label" => "first"], null);
        $id = $this->connection->getLastInsertedId();
        $worm->save($model, ["label" => "second"], null);
        self::assertFalse($worm->getIdentityMap()->hasIdentity("generated_items", ""));
        $worm->save($model, $known, null);
        $loaded = $worm->query($model)->fetchById($id);
        self::assertSame(["id" => 2, "label" => "first"], $loaded);
        $worm->save($model, $loaded, null);
        self::assertSame([], $this->updates());
        $loaded["label"] = "changed";
        $worm->save($model, $loaded, null);
        self::assertCount(1, $this->updates());
        self::assertSame(["old", "changed", "second"], array_column($this->connection->fetchAll("SELECT label FROM generated_items ORDER BY id"), "label"));
    }

    public function testSuccessfulOrphanRemovalNeedsNoExtraRead(): void
    {
        $parent = $this->worm->query($this->parent)->withRelationships(["items"])->fetchById(1);
        $start = count($this->connection->getLog());
        $this->worm->saveRelatedEntities($this->parent, "items", $parent, [], []);
        foreach (array_slice($this->connection->getLog(), $start) as $entry) {
            self::assertStringNotContainsString("SELECT", $entry["sql"]);
        }
        self::assertSame(0, $this->connection->fetchColumn("SELECT COUNT(*) FROM items WHERE id = 10"));
    }

    public function testBulkDeletionCannotSilentlyDiscardAnUpdateOrRecreateTheRow(): void
    {
        $worm = Worm::create($this->connection, trackChanges: true);
        $map = $worm->getIdentityMap();
        $removed = $worm->query($this->item)->fetchById(10);
        $kept = $worm->query($this->item)->fetchById(20);
        $worm->queryDelete($this->item)->executeById(10);
        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("items", "10."));
        $worm->save($this->item, $kept, null);
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "20."));
        try {
            $worm->save($this->item, $removed, null);
            self::fail("A previous identity cannot become an insert or a successful zero-row write.");
        } catch (RecordNotUpdated $exception) {
            self::assertSame("items", $exception->table);
        }
        self::assertSame(0, $this->connection->fetchColumn("SELECT COUNT(*) FROM items WHERE id = 10"));
        self::assertSame(IdentityMap::STATE_UNKNOWN, $map->getState("items", "10."));
    }

    public function testProjectionAndBulkUpdatesCannotSupplyAnIncorrectBaseline(): void
    {
        $worm = Worm::create($this->connection, trackChanges: true);
        $projected = $worm->query($this->item)->selectColumn("id")->selectExpression("2", "parent_id")->fetchById(10);
        $worm->save($this->item, $projected, null);
        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));

        $worm->queryUpdate($this->item)->setFields(["parent_id" => 1])->executeById(10);
        $worm->save($this->item, $projected, null);
        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));

        $partial = $worm->query($this->item)->selectColumn("id")->fetchById(10);
        $worm->save($this->item, $partial + ["parent_id" => null], null);
        self::assertNull($this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
    }

    /** @return list<string> */
    private function updates(): array
    {
        $updates = [];
        foreach ($this->connection->getLog() as $entry) {
            if (str_starts_with(ltrim($entry["sql"]), "UPDATE")) {
                $updates[] = $entry["sql"];
            }
        }

        return $updates;
    }
}
