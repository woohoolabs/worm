<?php

declare(strict_types=1);

namespace WoohooLabs\Worm;

use LogicException;
use RuntimeException;
use Throwable;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Execution\QueryExecutor;
use WoohooLabs\Worm\Model\ModelInterface;
use WoohooLabs\Worm\Query\DeleteQueryBuilder;
use WoohooLabs\Worm\Query\InsertQueryBuilder;
use WoohooLabs\Worm\Query\SelectQueryBuilder;
use WoohooLabs\Worm\Query\TruncateQueryBuilder;
use WoohooLabs\Worm\Query\UpdateQueryBuilder;

class Worm
{
    private ?IdentityMap $transactionSnapshot = null;
    private readonly QueryExecutor $queryExecutor;
    private readonly Persister $persister;

    public function __construct(
        private readonly ConnectionInterface $connection,
        IdentityMap $identityMap
    ) {
        $this->queryExecutor = new QueryExecutor($connection, $identityMap);
        $this->persister = new Persister($connection, $identityMap);
    }

    public function newUnitOfWork(): UnitOfWork
    {
        return new UnitOfWork($this);
    }

    public function query(ModelInterface $model): SelectQueryBuilder
    {
        return new SelectQueryBuilder($model, $this->queryExecutor);
    }

    public function queryInsert(ModelInterface $model): InsertQueryBuilder
    {
        return new InsertQueryBuilder($model, $this->queryExecutor);
    }

    public function queryUpdate(ModelInterface $model): UpdateQueryBuilder
    {
        return new UpdateQueryBuilder($model, $this->queryExecutor);
    }

    public function queryDelete(ModelInterface $model): DeleteQueryBuilder
    {
        return new DeleteQueryBuilder($model, $this->queryExecutor);
    }

    public function queryTruncate(ModelInterface $model): TruncateQueryBuilder
    {
        return new TruncateQueryBuilder($model, $this->queryExecutor);
    }

    /**
     * @param callable(): mixed $callback
     * @throws Throwable
     */
    public function transaction(callable $callback): void
    {
        $this->beginTransaction();
        try {
            $callback();
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();

            throw $e;
        }
    }

    public function beginTransaction(): void
    {
        if ($this->transactionSnapshot !== null) {
            throw new LogicException("Nested transactions are not supported.");
        }
        if ($this->connection->beginTransaction() === false) {
            throw new RuntimeException("Failed to begin the transaction.");
        }

        $this->transactionSnapshot = clone $this->getIdentityMap();
    }

    public function commit(): void
    {
        if ($this->connection->commit() === false) {
            throw new RuntimeException("Failed to commit the transaction.");
        }

        $this->transactionSnapshot = null;
    }

    public function rollback(): void
    {
        if ($this->connection->rollback() === false) {
            throw new RuntimeException("Failed to roll back the transaction.");
        }

        $snapshot = $this->transactionSnapshot;
        if ($snapshot !== null) {
            $this
                ->getIdentityMap()
                ->restore($snapshot);
        }
        $this->transactionSnapshot = null;
    }

    /** @param array<string, mixed> $record */
    public function save(ModelInterface $model, array $record, ?object $entity): void
    {
        $this->persister->save($model, $record, $entity);
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $relatedRecord
     */
    public function saveRelatedEntity(
        ModelInterface $model,
        string $relationship,
        array $record,
        array $relatedRecord,
        ?object $relatedEntity
    ): void {
        $this->persister->saveRelatedEntity($model, $relationship, $record, $relatedRecord, $relatedEntity);
    }

    /**
     * @param array<object|null> $relatedEntities
     * @param array<string, mixed> $record
     * @param array<array<string, mixed>> $relatedRecords
     */
    public function saveRelatedEntities(
        ModelInterface $model,
        string $relationship,
        array $record,
        array $relatedRecords,
        array $relatedEntities
    ): void {
        $this->writeAtomically(fn () => $this->persister->saveRelatedEntities($model, $relationship, $record, $relatedRecords, $relatedEntities));
    }

    /** @param callable(): void $save */
    private function writeAtomically(callable $save): void
    {
        if ($this->transactionSnapshot !== null) {
            $save();
        } else {
            $this->transaction($save);
        }
    }

    /** @param array<string, mixed> $record */
    public function updateVersioned(
        ModelInterface $model,
        array $record,
        int $expectedVersion,
        string $versionColumn = "version",
        ?object $entity = null
    ): void {
        $this->writeAtomically(fn () => $this->persister->updateVersioned($model, $record, $expectedVersion, $versionColumn, $entity));
    }

    public function deleteVersioned(ModelInterface $model, mixed $id, int $expectedVersion, string $versionColumn = "version"): void
    {
        $this->writeAtomically(fn () => $this->persister->deleteVersioned($model, $id, $expectedVersion, $versionColumn));
    }

    public function delete(ModelInterface $model, mixed $id): void
    {
        $this->persister->delete($model, $id);
    }

    public function getIdentityMap(): IdentityMap
    {
        return $this->queryExecutor->getIdentityMap();
    }

    public function getConnection(): ConnectionInterface
    {
        return $this->connection;
    }
}
