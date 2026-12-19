<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use InvalidArgumentException;
use NoDiscard;
use Override;
use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\KeyValue;
use WoohooLabs\Worm\Model\ModelInterface;

use function array_key_exists;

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

    #[NoDiscard]
    #[Override]
    public function getModel(): ModelInterface
    {
        return $this->relatedModel;
    }

    /**
     * @param array<string, mixed> $parent
     * @return array<string, mixed>
     */
    #[NoDiscard]
    public function getOwnerKey(array $parent): array
    {
        return isset($parent[$this->referencedKey]) ? [$this->foreignKey => $parent[$this->referencedKey]] : [];
    }

    /**
     * @param array<string, mixed> $child
     * @param array<string, mixed> $parent
     * @return array<string, mixed>
     */
    #[NoDiscard]
    public function bindOwner(array $parent, array $child): array
    {
        $key = $parent[$this->referencedKey] ?? null;
        if ($key === null) {
            throw new InvalidArgumentException("The parent record must contain the referenced key " . $this->referencedKey . ".");
        }

        if (array_key_exists($this->foreignKey, $child)) {
            if (KeyValue::normalize($child[$this->foreignKey]) !== KeyValue::normalize($key)) {
                throw new InvalidArgumentException("The child foreign key " . $this->foreignKey . " does not match the parent.");
            }
        }

        $child[$this->foreignKey] = $key;

        return $child;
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
                    $this->referencedKey,
                    $this->relatedModel->getTable(),
                    $this->foreignKey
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
                        $this->relatedModel->getTable(),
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
        return $this->insertOneRelationship(
            $entities,
            $relationshipName,
            $relatedEntities,
            $this->foreignKey,
            $this->referencedKey,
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
