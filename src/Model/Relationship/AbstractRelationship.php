<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Condition\ConditionBuilderInterface;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilder;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\ModelInterface;

use function array_key_exists;

abstract class AbstractRelationship implements RelationshipInterface, RelationshipBuilderInterface
{
    protected readonly bool $cascadedDelete;
    protected readonly SelectQueryBuilder $queryBuilder;

    public function __construct(
        protected readonly ModelInterface $parentModel,
        bool $isCascadedDelete
    ) {
        $this->cascadedDelete = $isCascadedDelete;
        $this->queryBuilder = new SelectQueryBuilder();
    }

    public function distinct(bool $isDistinct = true): RelationshipBuilderInterface
    {
        $this->queryBuilder->distinct($isDistinct);

        return $this;
    }

    public function where(ConditionBuilderInterface $where): RelationshipBuilderInterface
    {
        $this->queryBuilder->where($where);

        return $this;
    }

    public function addWhereGroup(ConditionBuilderInterface $where, string $operator = "AND"): RelationshipBuilderInterface
    {
        $this->queryBuilder->addWhereGroup($where, $operator);

        return $this;
    }

    public function groupBy(string $attribute): RelationshipBuilderInterface
    {
        $this->queryBuilder->groupBy($attribute);

        return $this;
    }

    public function groupByAttributes(array $attributes): RelationshipBuilderInterface
    {
        $this->queryBuilder->groupByAttributes($attributes);

        return $this;
    }

    public function having(ConditionBuilderInterface $having): RelationshipBuilderInterface
    {
        $this->queryBuilder->having($having);

        return $this;
    }

    public function orderBy(string $attribute, string $direction = "ASC"): RelationshipBuilderInterface
    {
        $this->queryBuilder->orderByAttribute($attribute, $direction);

        return $this;
    }

    public function limit(?int $limit): RelationshipBuilderInterface
    {
        $this->queryBuilder->limit($limit);

        return $this;
    }

    public function offset(?int $offset): RelationshipBuilderInterface
    {
        $this->queryBuilder->offset($offset);

        return $this;
    }

    public function toRelationship(): RelationshipInterface
    {
        return $this;
    }

    public function getParentModel(): ModelInterface
    {
        return $this->parentModel;
    }

    public function cascadeDelete(Persister $persister, string $relationshipName, mixed $parentId): void
    {
        if ($this->cascadedDelete === false) {
            return;
        }

        $identityMap = $persister->getIdentityMap();
        $parentType = $this->parentModel->getTable();
        $parentHash = $this->parentModel->getHashFromId($parentId);
        $relatedIds = $identityMap->getRelatedIds($parentType, $parentHash, $relationshipName);

        foreach ($relatedIds as $relatedHash => $relatedId) {
            $relatedHash = (string) $relatedHash;
            $type = $this->getModel()->getTable();
            $identityMap->setState($type, $relatedHash, IdentityMap::STATE_DELETED);
            $identityMap->setObject($type, $relatedHash, null);
            $identityMap->removeRelatedIdentity($parentType, $parentHash, $relationshipName, $relatedHash);
            $this->getModel()->cascadeDelete($persister, $relatedId);
        }
    }

    protected function getWhereCondition(
        array $entities,
        string $entityKey,
        string $prefix,
        string $foreignKey
    ): ConditionBuilderInterface {
        $values = [];
        foreach ($entities as $entity) {
            if (array_key_exists($entityKey, $entity)) {
                $values[] = $entity[$entityKey];
            }
        }

        if ($values === []) {
            $values[] = null;
        }

        return ConditionBuilder::create()
            ->inValues($foreignKey, $values, $prefix);
    }

    protected function insertOneRelationship(
        array $entities,
        string $relationshipName,
        array $relatedEntities,
        string $foreignKey,
        string $field,
        IdentityMap $identityMap
    ): array {
        $relatedEntityMap = $this->getEntityMapForOne($relatedEntities, $foreignKey);

        foreach ($entities as $key => $entity) {
            // Check if the entity has related entities
            if (isset($entity[$field], $relatedEntityMap[$entity[$field]]) === false) {
                continue;
            }

            $relatedEntity = $relatedEntityMap[$entity[$field]];

            // Add the related entity to the entity
            $entities[$key][$relationshipName] = $relatedEntity;

            // Add the related entity to the identity map
            $this->addOneToEntityMap($identityMap, $relationshipName, $entity, $relatedEntity);
        }

        return $entities;
    }

    protected function insertManyRelationship(
        array $entities,
        string $relationshipName,
        array $relatedEntities,
        string $foreignKey,
        string $field,
        IdentityMap $identityMap
    ): array {
        $relatedEntityMap = $this->getEntityMapForMany($relatedEntities, $foreignKey);

        foreach ($entities as $key => $entity) {
            // Check if the entity has related entities
            if (isset($entity[$field], $relatedEntityMap[$entity[$field]]) === false) {
                continue;
            }

            $relationship = $relatedEntityMap[$entity[$field]];

            // Add related entities to the entity
            $entities[$key][$relationshipName] = $relationship;

            // Add related entities to the identity map
            $this->addManyToEntityMap($identityMap, $relationshipName, $entity, $relationship);
        }

        return $entities;
    }

    protected function addManyToEntityMap(
        IdentityMap $identityMap,
        string $relationshipName,
        array $entity,
        array $relatedEntities
    ): void {
        foreach ($relatedEntities as $relatedEntity) {
            $this->addOneToEntityMap($identityMap, $relationshipName, $entity, $relatedEntity);
        }
    }

    protected function addOneToEntityMap(
        IdentityMap $identityMap,
        string $relationshipName,
        array $entity,
        array $relatedEntity
    ): void {
        $parentHash = $this->parentModel->getHash($entity);
        $relatedEntityType = $this->getModel()->getTable();
        $relatedEntityHash = $this->getModel()->getHash($relatedEntity);
        $relatedEntityId = $this->getModel()->getId($relatedEntity);
        if ($relatedEntityHash === "" || $parentHash === "") {
            return;
        }

        // Add related entity to the identity map
        $identityMap->addIdentity($relatedEntityType, $relatedEntityHash);

        // Add relationship to the identity map
        $identityMap->addRelatedIdentity(
            $this->parentModel->getTable(),
            $parentHash,
            $relationshipName,
            $relatedEntityType,
            $relatedEntityHash,
            $relatedEntityId
        );
    }

    private function getEntityMapForOne(array $entities, string $field): array
    {
        $entityMap = [];
        foreach ($entities as $entity) {
            if (isset($entity[$field]) === false) {
                continue;
            }

            $entityMap[$entity[$field]] = $entity;
        }

        return $entityMap;
    }

    private function getEntityMapForMany(array $entities, string $field): array
    {
        $entityMap = [];
        foreach ($entities as $entity) {
            if (isset($entity[$field]) === false) {
                continue;
            }

            $entityMap[$entity[$field]][] = $entity;
        }

        return $entityMap;
    }
}
