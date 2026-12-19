<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Execution;

use InvalidArgumentException;
use LogicException;
use RuntimeException;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Connection\UpdateRowCountMode;
use WoohooLabs\Larva\Query\Delete\DeleteQueryBuilder;
use WoohooLabs\Larva\Query\Insert\InsertQueryBuilder;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilder;
use WoohooLabs\Larva\Query\Update\UpdateQueryBuilder;
use WoohooLabs\Worm\Model\ModelInterface;
use WoohooLabs\Worm\Model\Relationship\BelongsToOneRelationship;
use WoohooLabs\Worm\Model\Relationship\HasManyThroughRelationship;
use WoohooLabs\Worm\Model\Relationship\HasOneRelationship;
use WoohooLabs\Worm\RecordNotUpdated;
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
    public function save(ModelInterface $model, array $record, ?object $entity, bool $trackChanges = true): void
    {
        $type = $model->getTable();
        $hash = $model->getHash($record);

        $state = $this->identityMap->getState($type, $hash);
        if ($state === IdentityMap::STATE_MANAGED || $state === IdentityMap::STATE_UNKNOWN) {
            $this->update($model, $record, $hash, $entity, $trackChanges);
        } else {
            $this->insert($model, $record, $entity, $trackChanges);
        }
    }

    /** @param array<string, mixed> $record */
    public function updateVersioned(
        ModelInterface $model,
        array $record,
        int $expectedVersion,
        string $versionColumn,
        ?object $entity,
        bool $trackChanges = true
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
            ->setValues($this->identityMap->getChangedColumns($model, $hash, $record, $versionColumn, $expectedVersion, $trackChanges))
            ->where($condition);
        $affectedRows = $query->executeStatement($this->connection);
        $this->ensureVersionMatched($type, $expectedVersion, $affectedRows);

        $this->identityMap->acceptUpdate($type, $hash, $record, $versionColumn, $expectedVersion, $trackChanges);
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
        ?object $relatedEntity,
        bool $trackChanges = true
    ): void {
        $this->persistRelatedRecord($model, $relationship, $record, $relatedRecord, $relatedEntity, $trackChanges);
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
        array $relatedObjects,
        bool $trackChanges = true
    ): void {
        $association = $model->getRelationship($relationship);
        if ($association instanceof HasManyThroughRelationship || $association instanceof BelongsToOneRelationship) {
            throw new LogicException("A shared relationship cannot own the records removed from a collection.");
        }
        $relatedModel = $association->getModel();

        $relatedHashes = [];
        foreach ($relatedRecords as $key => $relatedRecord) {
            $relatedObject = $relatedObjects[$key] ?? null;

            $relatedHash = $this->persistRelatedRecord($model, $relationship, $record, $relatedRecord, $relatedObject, $trackChanges);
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
        ?object $relatedEntity,
        bool $trackChanges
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

        $this->save($relatedModel, $relatedRecord, $relatedEntity, $trackChanges);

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
    private function insert(ModelInterface $model, array $record, ?object $entity, bool $trackChanges): void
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
        if ($hash === "") {
            // A generated key must be read back before tracking this row. Other identities are unaffected.
            return;
        }

        $this->identityMap->addIdentity($type, $hash, $entity);
        $this->identityMap->rememberRecord($type, $hash, $record, $trackChanges);
    }

    /** @param array<string, mixed> $record */
    private function update(ModelInterface $model, array $record, string $hash, ?object $entity, bool $trackChanges): void
    {
        $type = $model->getTable();
        $id = $model->getId($record);

        $changes = $this->identityMap->getChangedColumns($model, $hash, $record, trackChanges: $trackChanges);
        if ($changes !== []) {
            $query = UpdateQueryBuilder::create()
                ->table($type)
                ->setValues($changes)
                ->where($model->createConditionBuilder($id));

            if ($this->identityMap->getState($type, $hash) === IdentityMap::STATE_UNKNOWN) {
                if ($query->executeStatement($this->connection) === 0) {
                    $this->ensureUpdateMatched($model, $id);
                }
                $this->identityMap->addIdentity($type, $hash);
            } elseif ($query->execute($this->connection) === false) {
                throw new RuntimeException("Failed to update the record.");
            }

            $this->identityMap->acceptUpdate($type, $hash, $record, trackChanges: $trackChanges);
            $this->identityMap->observeRecord($type, $hash, $record);
        }

        if ($changes !== [] || $entity !== null) {
            $this->identityMap->setObject($type, $hash, $entity);
        }
    }

    private function ensureUpdateMatched(ModelInterface $model, mixed $id): void
    {
        if (
            $this->connection->getUpdateRowCountMode() === UpdateRowCountMode::MatchedRows ||
            $this->getCurrentRow($model, $id, $model->getPrimaryKeys()) === null
        ) {
            throw new RecordNotUpdated($model->getTable());
        }
    }

    /**
     * A plain read can return an earlier snapshot after a concurrent delete or ownership change.
     *
     * @param array<string> $columns
     * @return array<string, mixed>|null
     */
    private function getCurrentRow(ModelInterface $model, mixed $id, array $columns): ?array
    {
        $query = SelectQueryBuilder::create()
            ->selectColumns($columns)
            ->from($model->getTable())
            ->where($model->createConditionBuilder($id));

        return $this->connection->fetchCurrentRows($query)[0] ?? null;
    }

    /** @param array<string, mixed> $ownerKey */
    private function doDelete(ModelInterface $model, mixed $id, array $ownerKey = []): void
    {
        $type = $model->getTable();
        $hash = $model->getHashFromId($id);

        $state = $this->identityMap->getState($type, $hash);
        if ($state !== IdentityMap::STATE_MANAGED && $state !== IdentityMap::STATE_UNKNOWN) {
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

        $affectedRows = $query->executeStatement($this->connection);
        if ($affectedRows === 0 && $ownerKey !== []) {
            // A surviving child has moved to another owner. Its cached object still refers to the old one.
            $row = $this->getCurrentRow($model, $id, array_keys($ownerKey));
            if ($row !== null) {
                $this->identityMap->setObject($type, $hash, null);
                $this->identityMap->rememberRecord($type, $hash, $row);
                $this->identityMap->observeRecord($type, $hash, $row);

                return;
            }
        }

        $model->cascadeDelete($this, $id);
        $this->identityMap->setState($type, $hash, IdentityMap::STATE_DELETED);
    }
}
