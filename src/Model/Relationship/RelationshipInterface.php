<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use NoDiscard;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\ModelInterface;

interface RelationshipInterface
{
    #[NoDiscard]
    public function getParentModel(): ModelInterface;

    #[NoDiscard]
    public function getModel(): ModelInterface;

    /** @param array<array<string, mixed>> $entities */
    #[NoDiscard]
    public function getQueryBuilder(array $entities): SelectQueryBuilderInterface;

    public function connectToParent(SelectQueryBuilderInterface $selectQueryBuilder): void;

    /**
     * @param array<array<string, mixed>> $entities
     * @param array<array<string, mixed>> $relatedEntities
     * @return array<array<string, mixed>>
     */
    #[NoDiscard]
    public function matchRelationship(
        array $entities,
        string $relationshipName,
        array $relatedEntities,
        IdentityMap $identityMap
    ): array;

    /** @param array<string, mixed> $parentEntity */
    public function addRelationshipToIdentityMap(
        IdentityMap $identityMap,
        string $relationshipName,
        array $parentEntity
    ): void;

    public function cascadeDelete(Persister $persister, string $relationshipName, mixed $parentId): void;
}
