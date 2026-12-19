<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use NoDiscard;
use Override;
use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\ModelInterface;

class BelongsToOneRelationship extends AbstractRelationship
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

    #[NoDiscard]
    #[Override]
    public function getModel(): ModelInterface
    {
        return $this->relatedModel;
    }

    #[NoDiscard]
    #[Override]
    public function getQueryBuilder(array $entities): SelectQueryBuilderInterface
    {
        $queryBuilder = $this->createRelatedQuery($entities);

        return $queryBuilder
            ->selectColumn("*")
            ->from($this->relatedModel->getTable())
            ->addWhereGroup(
                $this->getWhereCondition(
                    $entities,
                    $this->foreignKey,
                    $this->relatedModel->getTable(),
                    $this->referencedKey
                )
            );
    }

    #[Override]
    public function connectToParent(SelectQueryBuilderInterface $selectQueryBuilder): void
    {
        $selectQueryBuilder
            ->addWhereGroup(
                ConditionBuilder::create()
                    ->columnToColumn(
                        $this->foreignKey,
                        "=",
                        $this->referencedKey,
                        $this->parentModel->getTable(),
                        $this->relatedModel->getTable()
                    )
            );
    }

    #[NoDiscard]
    #[Override]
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
            $this->referencedKey,
            $this->foreignKey,
            $identityMap
        );
    }

    #[Override]
    public function addRelationshipToIdentityMap(
        IdentityMap $identityMap,
        string $relationshipName,
        array $parentEntity
    ): void {
        if (isset($parentEntity[$relationshipName])) {
            $this->addOneToEntityMap($identityMap, $relationshipName, $parentEntity, $parentEntity[$relationshipName]);
        }
    }
}
