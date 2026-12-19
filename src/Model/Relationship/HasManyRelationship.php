<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model\Relationship;

use NoDiscard;
use Override;
use WoohooLabs\Worm\Execution\IdentityMap;

class HasManyRelationship extends HasOneRelationship
{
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
        $this->addManyToEntityMap($identityMap, $relationshipName, $parentEntity, $parentEntity[$relationshipName] ?? []);
    }
}
