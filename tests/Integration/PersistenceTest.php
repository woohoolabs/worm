<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Integration;

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WoohooLabs\Larva\Connection\MySqlPdoConnection;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;
use WoohooLabs\Worm\Query\ConditionBuilder;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\VersionConflict;
use WoohooLabs\Worm\Worm;

use function array_column;
use function bin2hex;
use function getenv;
use function random_bytes;
use function str_starts_with;

final class PersistenceTest extends TestCase
{
    private MySqlPdoConnection $connection;
    private Worm $worm;
    private RecordModel $parent;
    private RecordModel $item;

    protected function setUp(): void
    {
        $host = getenv("MYSQL_TEST_HOST");
        if ($host === false) {
            self::markTestSkipped("Set MYSQL_TEST_HOST to run the MySQL integration tests.");
        }

        $port = getenv("MYSQL_TEST_PORT");
        $this->connection = new MySqlPdoConnection(
            $host,
            $port === false ? 3306 : (int) $port,
            "probe",
            "root",
            (string) getenv("MYSQL_TEST_PASSWORD"),
            isLogging: true
        );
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
        $this->worm
            ->query($this->item)
            ->fetchById(20);
        self::assertArrayHasKey("items", $row);
        $this->worm->saveRelatedEntities($this->parent, "items", $row, relatedRecords: $row["items"], relatedEntities: []);

        foreach ($this->connection->getLog() as $entry) {
            self::assertFalse(str_starts_with($entry["sql"], "DELETE"));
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
            $this->worm
                ->query($parent)
                ->withRelationships(["items"])
                ->fetchAll();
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

    public function testUpdateAndDeleteByIdCanBeReused(): void
    {
        $update = $this->worm
            ->queryUpdate($this->item)
            ->setFields(["parent_id" => null]);
        self::assertTrue($update->executeById(10));
        self::assertTrue($update->executeById(20));
        self::assertSame(2, $this->connection->fetchColumn("SELECT COUNT(*) FROM items WHERE parent_id IS NULL"));
        $delete = $this->worm->queryDelete($this->item);
        self::assertTrue($delete->executeById(10));
        self::assertTrue($delete->executeById(20));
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
        $this->connection->execute("UPDATE items SET parent_id = 2 WHERE id = 10");

        $this->worm->saveRelatedEntities($this->parent, "items", $parent, [], []);
        self::assertSame(2, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
        $map = $this->worm->getIdentityMap();
        self::assertSame(IdentityMap::STATE_MANAGED, $map->getState("items", "10."));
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
}
