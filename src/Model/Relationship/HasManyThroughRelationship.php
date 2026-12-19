<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use NoDiscard;
use Override;
use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\ModelInterface;

class HasManyThroughRelationship extends AbstractRelationship
{
    private const string PARENT_KEY = "__worm_junction_parent";

    public function __construct(
        ModelInterface $parentModel,
        private readonly string $referencedKey1,
        private readonly ModelInterface $junctionModel,
        private readonly string $foreignKey1,
        private readonly string $foreignKey2,
        private readonly ModelInterface $relatedModel,
        private readonly string $referencedKey2,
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
            ->selectColumn("*", $this->relatedModel->getTable())
            ->selectColumn($this->foreignKey1, $this->junctionModel->getTable(), self::PARENT_KEY)
            ->from($this->relatedModel->getTable())
            ->join($this->junctionModel->getTable())
            ->on(
                ConditionBuilder::create()
                    ->columnToColumn(
                        $this->foreignKey2,
                        "=",
                        $this->referencedKey2,
                        $this->junctionModel->getTable(),
                        $this->relatedModel->getTable()
                    )
            )
            ->addWhereGroup(
                $this->getWhereCondition(
                    $entities,
                    $this->referencedKey1,
                    $this->junctionModel->getTable(),
                    $this->foreignKey1
                )
            );
    }

    #[Override]
    public function cascadeDelete(Persister $persister, string $relationshipName, mixed $parentId): void
    {
        // Deleting an owner can cascade to its junction rows. The target rows belong to their own table.
    }

    #[Override]
    public function connectToParent(SelectQueryBuilderInterface $selectQueryBuilder): void
    {
        $selectQueryBuilder
            ->join($this->junctionModel->getTable())
            ->on(
                ConditionBuilder::create()
                    ->columnToColumn(
                        $this->foreignKey2,
                        "=",
                        $this->referencedKey2,
                        $this->junctionModel->getTable(),
                        $this->relatedModel->getTable()
                    )
            )
            ->addWhereGroup(
                ConditionBuilder::create()
                    ->columnToColumn(
                        $this->foreignKey1,
                        "=",
                        $this->referencedKey1,
                        $this->junctionModel->getTable(),
                        $this->parentModel->getTable()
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
        return $this->insertManyRelationship(
            $entities,
            $relationshipName,
            $relatedEntities,
            self::PARENT_KEY,
            $this->referencedKey1,
            $identityMap,
            true
        );
    }

    #[Override]
    public function addRelationshipToIdentityMap(
        IdentityMap $identityMap,
        string $relationshipName,
        array $parentEntity
    ): void {
        $this->addManyToEntityMap($identityMap, $relationshipName, $parentEntity, $parentEntity[$relationshipName] ?? []);
    }
}
