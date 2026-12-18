<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Execution;

use InvalidArgumentException;
use LogicException;
use RuntimeException;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Query\Delete\DeleteQueryBuilder;
use WoohooLabs\Larva\Query\Insert\InsertQueryBuilder;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilder;
use WoohooLabs\Larva\Query\Update\UpdateQueryBuilder;
use WoohooLabs\Worm\Model\ModelInterface;
use WoohooLabs\Worm\Model\Relationship\BelongsToOneRelationship;
use WoohooLabs\Worm\Model\Relationship\HasManyThroughRelationship;
use WoohooLabs\Worm\Model\Relationship\HasOneRelationship;
use WoohooLabs\Worm\VersionConflict;

use function array_diff_key;
use function array_key_exists;
use function array_keys;
use function array_values;
use function preg_match;
use function strcasecmp;

use const PHP_INT_MAX;

class Persister
{
    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly IdentityMap $identityMap
    ) {
    }

    /** @param array<string, mixed> $record */
    public function save(ModelInterface $model, array $record, ?object $entity): void
    {
        $type = $model->getTable();
        $hash = $model->getHash($record);

        if ($this->identityMap->getState($type, $hash) === IdentityMap::STATE_MANAGED) {
            $this->update($model, $record, $hash, $entity);
        } else {
            $this->insert($model, $record, $entity);
        }
    }

    /** @param array<string, mixed> $record */
    public function updateVersioned(
        ModelInterface $model,
        array $record,
        int $expectedVersion,
        string $versionColumn,
        ?object $entity
    ): void {
        $this->validateVersion($model, $expectedVersion, $versionColumn);
        if ($expectedVersion === PHP_INT_MAX) {
            throw new InvalidArgumentException("The version cannot be incremented.");
        }
        $nextVersion = $expectedVersion + 1;
        if (array_key_exists($versionColumn, $record) && $record[$versionColumn] !== $nextVersion) {
            throw new InvalidArgumentException("The record version must advance exactly once.");
        }
        $record[$versionColumn] = $nextVersion;
        $type = $model->getTable();
        $hash = $model->getHash($record);
        $condition = $model->createConditionBuilder($model->getId($record));
        $condition->and()->columnToValue($versionColumn, "=", $expectedVersion);

        $query = UpdateQueryBuilder::create()
            ->table($type)
            ->setValues($record)
            ->where($condition);
        $affectedRows = $query->executeStatement($this->connection);
        $this->ensureVersionMatched($type, $expectedVersion, $affectedRows);

        $this->identityMap->observeRecord($type, $hash, $record);
        $this->identityMap->addIdentity($type, $hash);
        $this->identityMap->setObject($type, $hash, $entity);
    }

    public function deleteVersioned(ModelInterface $model, mixed $id, int $expectedVersion, string $versionColumn): void
    {
        $this->validateVersion($model, $expectedVersion, $versionColumn);
        $type = $model->getTable();
        $condition = $model->createConditionBuilder($id);
        $condition->and()->columnToValue($versionColumn, "=", $expectedVersion);

        $query = DeleteQueryBuilder::create()
            ->from($type)
            ->where($condition);
        $affectedRows = $query->executeStatement($this->connection);
        $this->ensureVersionMatched($type, $expectedVersion, $affectedRows);

        $model->cascadeDelete($this, $id);
        $this->identityMap->setState($type, $model->getHashFromId($id), IdentityMap::STATE_DELETED);
    }

    private function validateVersion(ModelInterface $model, int $expectedVersion, string $versionColumn): void
    {
        if ($expectedVersion < 0) {
            throw new InvalidArgumentException("The expected version must be non-negative.");
        }
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $versionColumn) !== 1) {
            throw new InvalidArgumentException("The version column must be an unqualified identifier.");
        }
        foreach ($model->getPrimaryKeys() as $key) {
            if (strcasecmp($versionColumn, $key) === 0) {
                throw new InvalidArgumentException("The version cannot be part of the primary key.");
            }
        }
    }

    private function ensureVersionMatched(string $table, int $expectedVersion, int $affectedRows): void
    {
        if ($affectedRows === 0) {
            throw new VersionConflict($table, $expectedVersion);
        }
        if ($affectedRows !== 1) {
            throw new RuntimeException("Expected exactly one affected row for a versioned write.");
        }
    }

    public function delete(ModelInterface $model, mixed $id): void
    {
        $this->doDelete($model, $id);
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
        $this->persistRelatedRecord($model, $relationship, $record, $relatedRecord, $relatedEntity);
    }

    /**
     * @param array<object|null> $relatedObjects
     * @param array<string, mixed> $record
     * @param array<array<string, mixed>> $relatedRecords
     */
    public function saveRelatedEntities(
        ModelInterface $model,
        string $relationship,
        array $record,
        array $relatedRecords,
        array $relatedObjects
    ): void {
        $association = $model->getRelationship($relationship);
        if ($association instanceof HasManyThroughRelationship || $association instanceof BelongsToOneRelationship) {
            throw new LogicException("A shared relationship cannot own the records removed from a collection.");
        }
        $relatedModel = $association->getModel();

        $relatedHashes = [];
        foreach ($relatedRecords as $key => $relatedRecord) {
            $relatedObject = $relatedObjects[$key] ?? null;

            $relatedHash = $this->persistRelatedRecord($model, $relationship, $record, $relatedRecord, $relatedObject);
            $relatedHashes[$relatedHash] = true;
        }

        $type = $model->getTable();
        $hash = $model->getHash($record);

        $deletedIds = array_diff_key($this->identityMap->getRelatedIds($type, $hash, $relationship), $relatedHashes);

        $ownerKey = $association instanceof HasOneRelationship ? $association->getOwnerKey($record) : [];
        if ($deletedIds !== [] && $association instanceof HasOneRelationship && $ownerKey === []) {
            throw new InvalidArgumentException("The parent record must contain the referenced key to remove a child.");
        }
        foreach ($deletedIds as $deletedHash => $deletedId) {
            $this->doDelete($relatedModel, $deletedId, $ownerKey);
            $this->identityMap->removeRelatedIdentity($type, $hash, $relationship, (string) $deletedHash);
        }
    }

    public function getIdentityMap(): IdentityMap
    {
        return $this->identityMap;
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $relatedRecord
     */
    private function persistRelatedRecord(
        ModelInterface $model,
        string $relationship,
        array $record,
        array $relatedRecord,
        ?object $relatedEntity
    ): string {
        $type = $model->getTable();
        $hash = $model->getHash($record);

        $association = $model->getRelationship($relationship);
        if ($association instanceof HasManyThroughRelationship) {
            throw new LogicException("Save junction records through the junction model.");
        }
        if ($association instanceof HasOneRelationship) {
            $relatedRecord = $association->bindOwner($record, $relatedRecord);
        }
        $relatedModel = $association->getModel();
        $relatedType = $relatedModel->getTable();
        $relatedHash = $relatedModel->getHash($relatedRecord);
        $relatedId = $relatedModel->getId($relatedRecord);

        if ($hash === "" || $relatedHash === "") {
            throw new InvalidArgumentException("A relationship requires complete primary keys on both records.");
        }

        $this->save($relatedModel, $relatedRecord, $relatedEntity);

        $this->identityMap->addRelatedIdentity(
            $type,
            $hash,
            $relationship,
            $relatedType,
            $relatedHash,
            $relatedId,
            $association instanceof HasOneRelationship ? $association->getOwnerKey($record) : []
        );

        return $relatedHash;
    }

    /** @param array<string, mixed> $record */
    private function insert(ModelInterface $model, array $record, ?object $entity): void
    {
        $query = InsertQueryBuilder::create()
            ->into($model->getTable())
            ->columns(array_keys($record))
            ->values(array_values($record));

        if ($query->execute($this->connection) === false) {
            throw new RuntimeException("Failed to insert the record.");
        }

        $type = $model->getTable();
        $hash = $model->getHash($record);
        if ($hash !== "") {
            $this->identityMap->addIdentity($type, $hash, $entity);
        }
    }

    /** @param array<string, mixed> $record */
    private function update(ModelInterface $model, array $record, string $hash, ?object $entity): void
    {
        $type = $model->getTable();
        $id = $model->getId($record);

        $query = UpdateQueryBuilder::create()
            ->table($model->getTable())
            ->setValues($record)
            ->where($model->createConditionBuilder($id));

        if ($query->execute($this->connection) === false) {
            throw new RuntimeException("Failed to update the record.");
        }

        $this->identityMap->observeRecord($type, $hash, $record);
        if ($entity !== null) {
            $this->identityMap->setObject($type, $hash, $entity);
        }
    }

    /** @param array<string, mixed> $ownerKey */
    private function doDelete(ModelInterface $model, mixed $id, array $ownerKey = []): void
    {
        $type = $model->getTable();
        $hash = $model->getHashFromId($id);

        if ($this->identityMap->getState($type, $hash) !== IdentityMap::STATE_MANAGED) {
            return;
        }

        $condition = $model->createConditionBuilder($id);
        foreach ($ownerKey as $column => $value) {
            $condition
                ->and()
                ->columnToValue($column, "=", $value);
        }
        $query = DeleteQueryBuilder::create()
            ->from($model->getTable())
            ->where($condition);

        if ($query->execute($this->connection) === false) {
            throw new RuntimeException("Failed to delete the record.");
        }

        // Larva returns execution success even when the ownership predicate matched zero rows.
        if ($ownerKey !== []) {
            $remaining = SelectQueryBuilder::create()
                ->selectColumns(array_keys($ownerKey))
                ->from($type)
                ->where($model->createConditionBuilder($id))
                ->lockForUpdate()
                ->fetchAll($this->connection);
            foreach ($remaining as $row) {
                $this->identityMap->observeRecord($type, $hash, $row);

                return;
            }
        }

        $model->cascadeDelete($this, $id);
        $this->identityMap->setState($type, $hash, IdentityMap::STATE_DELETED);
    }
}
