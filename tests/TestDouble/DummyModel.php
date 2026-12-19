<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

use NoDiscard;
use Override;
use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Condition\ConditionBuilderInterface;
use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\ModelInterface;
use WoohooLabs\Worm\Model\Relationship\HasOneRelationship;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;

class DummyModel implements ModelInterface
{
    #[NoDiscard]
    #[Override]
    public function getColumnType(string $column): ColumnType
    {
        return ColumnType::Strict;
    }

    #[NoDiscard]
    #[Override]
    public function getTable(): string
    {
        return "";
    }

    #[NoDiscard]
    #[Override]
    public function getPrimaryKeys(): array
    {
        return [];
    }

    #[NoDiscard]
    #[Override]
    public function getRelationshipNames(): array
    {
        return [];
    }

    #[NoDiscard]
    #[Override]
    public function getRelationship(string $name): RelationshipInterface
    {
        return new HasOneRelationship(new DummyModel(), new DummyModel(), "", "");
    }

    #[NoDiscard]
    #[Override]
    public function getId(array $record): mixed
    {
        return "";
    }

    #[NoDiscard]
    #[Override]
    public function getHash(array $record): string
    {
        return "";
    }

    #[NoDiscard]
    #[Override]
    public function getHashFromId(mixed $id): string
    {
        return "";
    }

    #[NoDiscard]
    #[Override]
    public function createConditionBuilder(mixed $id): ConditionBuilderInterface
    {
        return new ConditionBuilder();
    }

    #[Override]
    public function addRelationshipsToIdentityMap(IdentityMap $identityMap, array $entity): void
    {
    }

    #[Override]
    public function cascadeDelete(Persister $persister, mixed $id): void
    {
    }
}
