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

use function array_diff_key;
use function array_keys;
use function array_values;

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
