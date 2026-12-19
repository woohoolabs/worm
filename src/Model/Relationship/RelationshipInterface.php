<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\ModelInterface;

interface RelationshipInterface
{
    public function getParentModel(): ModelInterface;

    public function getModel(): ModelInterface;

    /** @param array<array<string, mixed>> $entities */
    public function getQueryBuilder(array $entities): SelectQueryBuilderInterface;

    public function connectToParent(SelectQueryBuilderInterface $selectQueryBuilder): void;

    /**
     * @param array<array<string, mixed>> $entities
     * @param array<array<string, mixed>> $relatedEntities
     * @return array<array<string, mixed>>
     */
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
