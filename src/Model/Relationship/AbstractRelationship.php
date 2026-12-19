<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use NoDiscard;
use Override;
use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Condition\ConditionBuilderInterface;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilder;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\ModelInterface;

use function array_slice;
use function count;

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

    #[Override]
    public function distinct(bool $isDistinct = true): RelationshipBuilderInterface
    {
        $this->queryBuilder->distinct($isDistinct);

        return $this;
    }

    #[Override]
    public function where(ConditionBuilderInterface $where): RelationshipBuilderInterface
    {
        $this->queryBuilder->where($where);

        return $this;
    }

    #[Override]
    public function addWhereGroup(ConditionBuilderInterface $where, string $operator = "AND"): RelationshipBuilderInterface
    {
        $this->queryBuilder->addWhereGroup($where, $operator);

        return $this;
    }

    #[Override]
    public function groupBy(string $attribute): RelationshipBuilderInterface
    {
        $this->queryBuilder->groupBy($attribute);

        return $this;
    }

    #[Override]
    public function groupByAttributes(array $attributes): RelationshipBuilderInterface
    {
        $this->queryBuilder->groupByAttributes($attributes);

        return $this;
    }

    #[Override]
    public function having(ConditionBuilderInterface $having): RelationshipBuilderInterface
    {
        $this->queryBuilder->having($having);

        return $this;
    }

    #[Override]
    public function orderBy(string $attribute, string $direction = "ASC"): RelationshipBuilderInterface
    {
        $this->queryBuilder->orderByAttribute($attribute, $direction);

        return $this;
    }

    #[Override]
    public function limit(?int $limit): RelationshipBuilderInterface
    {
        $this->queryBuilder->limit($limit);

        return $this;
    }

    #[Override]
    public function offset(?int $offset): RelationshipBuilderInterface
    {
        $this->queryBuilder->offset($offset);

        return $this;
    }

    #[NoDiscard]
    #[Override]
    public function toRelationship(): RelationshipInterface
    {
        return $this;
    }

    #[NoDiscard]
    #[Override]
    public function getParentModel(): ModelInterface
    {
        return $this->parentModel;
    }

    #[Override]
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
            $identityMap->removeRelatedIdentity($parentType, $parentHash, $relationshipName, $relatedHash);
            $this->getModel()->cascadeDelete($persister, $relatedId);
            $identityMap->setState($type, $relatedHash, IdentityMap::STATE_DELETED);
        }
    }

    /** @param array<array<string, mixed>> $parents */
    #[NoDiscard]
    protected function createRelatedQuery(array $parents): SelectQueryBuilder
    {
        $query = clone $this->queryBuilder;
        if (count($parents) > 1) {
            // LIMIT on the batched SELECT would apply to all parents together.
            $query
                ->limit(null)
                ->offset(null);
        }

        return $query;
    }

    /** @param array<array<string, mixed>> $entities */
    #[NoDiscard]
    protected function getWhereCondition(
        array $entities,
        string $entityKey,
        string $prefix,
        string $foreignKey
    ): ConditionBuilderInterface {
        $values = [];
        foreach ($entities as $entity) {
            if (isset($entity[$entityKey])) {
                $values[] = $entity[$entityKey];
            }
        }

        return ConditionBuilder::create()
            ->inValues($foreignKey, $values, $prefix);
    }

    /**
     * @param array<array<string, mixed>> $entities
     * @param array<array<string, mixed>> $relatedEntities
     * @return array<array<string, mixed>>
     */
    #[NoDiscard]
    protected function insertOneRelationship(
        array $entities,
        string $relationshipName,
        array $relatedEntities,
        string $foreignKey,
        string $field,
        IdentityMap $identityMap
    ): array {
        $relatedEntityMap = $this->groupRelatedRows($relatedEntities, $foreignKey, count($entities) > 1);

        foreach ($entities as $key => $entity) {
            // Check if the entity has related entities
            if (isset($entity[$field], $relatedEntityMap[$entity[$field]]) === false) {
                continue;
            }

            $relatedEntity = $relatedEntityMap[$entity[$field]][0];

            // Add the related entity to the entity
            $entities[$key][$relationshipName] = $relatedEntity;

            // Add the related entity to the identity map
            $this->addOneToEntityMap($identityMap, $relationshipName, $entity, $relatedEntity);
        }

        return $entities;
    }

    /**
     * @param array<array<string, mixed>> $entities
     * @param array<array<string, mixed>> $relatedEntities
     * @return array<array<string, mixed>>
     */
    #[NoDiscard]
    protected function insertManyRelationship(
        array $entities,
        string $relationshipName,
        array $relatedEntities,
        string $foreignKey,
        string $field,
        IdentityMap $identityMap,
        bool $removeGroupingKey = false
    ): array {
        $relatedEntityMap = $this->groupRelatedRows($relatedEntities, $foreignKey, count($entities) > 1, $removeGroupingKey);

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

    /**
     * @param array<string, mixed> $entity
     * @param array<array<string, mixed>> $relatedEntities
     */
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

    /**
     * @param array<string, mixed> $entity
     * @param array<string, mixed> $relatedEntity
     */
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

        // A parent factory may be hydrating rows from before a bulk write.
        if ($identityMap->getState($relatedEntityType, $relatedEntityHash) === IdentityMap::STATE_UNKNOWN) {
            return;
        }

        $identityMap->addIdentity($relatedEntityType, $relatedEntityHash);

        // Add relationship to the identity map
        $identityMap->addRelatedIdentity(
            $this->parentModel->getTable(),
            $parentHash,
            $relationshipName,
            $relatedEntityType,
            $relatedEntityHash,
            $relatedEntityId,
            $this instanceof HasOneRelationship ? $this->getOwnerKey($entity) : []
        );
    }

    /**
     * @param array<array<string, mixed>> $rows
     * @return array<array-key, non-empty-list<array<string, mixed>>>
     */
    #[NoDiscard]
    private function groupRelatedRows(array $rows, string $field, bool $batched, bool $removeGroupingKey = false): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if (!isset($row[$field])) {
                continue;
            }

            $key = $row[$field];
            if ($removeGroupingKey) {
                unset($row[$field]);
            }
            $groups[$key][] = $row;
        }

        $offset = $this->queryBuilder->getOffset() ?? 0;
        $limit = $this->queryBuilder->getLimit();
        if ($batched && ($offset !== 0 || $limit !== null)) {
            foreach ($groups as $key => $group) {
                $window = array_slice($group, $offset, $limit);
                if ($window === []) {
                    unset($groups[$key]);
                } else {
                    $groups[$key] = $window;
                }
            }
        }

        return $groups;
    }
}
