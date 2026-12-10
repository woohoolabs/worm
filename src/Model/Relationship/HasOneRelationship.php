<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\ModelInterface;

class HasOneRelationship extends AbstractRelationship
{
    public function __construct(
        ModelInterface $parentModel,
        protected readonly ModelInterface $relatedModel,
        protected readonly string $foreignKey,
        protected readonly string $referencedKey,
        bool $isCascadedDelete = false
    ) {
        parent::__construct($parentModel, $isCascadedDelete);
    }

    public function getModel(): ModelInterface
    {
        return $this->relatedModel;
    }

    public function getOwnerKey(array $parent): array
    {
        return isset($parent[$this->referencedKey]) ? [$this->foreignKey => $parent[$this->referencedKey]] : [];
    }

    public function getQueryBuilder(array $entities): SelectQueryBuilderInterface
    {
        $queryBuilder = $this->createRelatedQuery($entities);

        return $queryBuilder
            ->selectColumn("*")
            ->from($this->relatedModel->getTable())
            ->addWhereGroup(
                $this->getWhereCondition(
                    $entities,
                    $this->referencedKey,
                    $this->relatedModel->getTable(),
                    $this->foreignKey
                )
            );
    }

    public function connectToParent(SelectQueryBuilderInterface $selectQueryBuilder): void
    {
        $selectQueryBuilder
            ->addWhereGroup(
                ConditionBuilder::create()
                    ->columnToColumn(
                        $this->foreignKey,
                        "=",
                        $this->referencedKey,
                        $this->relatedModel->getTable(),
                        $this->parentModel->getTable()
                    )
            );
    }

    public function matchRelationship(
        array $entities,
        string $relationshipName,
        array $relatedEntities,
        IdentityMap $identityMap
    ): array {
        return $this->insertOneRelationship(
            $entities,
            $relationshipName,
            $relatedEntities,
            $this->foreignKey,
            $this->referencedKey,
            $identityMap
        );
    }

    public function addRelationshipToIdentityMap(
        IdentityMap $identityMap,
        string $relationshipName,
        array $parentEntity
    ): void {
        $this->addOneToEntityMap($identityMap, $relationshipName, $parentEntity, $parentEntity[$relationshipName]);
    }
}
