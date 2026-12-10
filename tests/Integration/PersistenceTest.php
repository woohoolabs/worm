<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Integration;

use PHPUnit\Framework\TestCase;
use WoohooLabs\Larva\Connection\MySqlPdoConnection;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\Worm;

use function array_column;
use function getenv;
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

    public function testSavingAnUnchangedListPreservesRowsOfAnotherParent(): void
    {
        $row = $this->worm
            ->query($this->parent)
            ->withRelationships(["items", "notes"])
            ->fetchById(1);
        $this->worm
            ->query($this->item)
            ->fetchById(20);
        $this->worm->saveRelatedEntities($this->parent, "items", $row, $row["items"], []);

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
        $this->worm->saveRelatedEntities($this->parent, "items", $parent, $parent["items"], []);
        self::assertSame(1, $this->connection->fetchColumn("SELECT parent_id FROM items WHERE id = 10"));
    }

    public function testCascadeInvalidatesChildAndRemovesParentLink(): void
    {
        $this->worm
            ->query($this->parent)
            ->withRelationships(["items"])
            ->fetchById(1);
        $this->worm->delete($this->parent, 1);

        $map = $this->worm->getIdentityMap();
        self::assertSame(IdentityMap::STATE_DELETED, $map->getState("items", "10."));
        self::assertSame([], $map->getRelatedIds("parents", "1.", "items"));
    }
}
