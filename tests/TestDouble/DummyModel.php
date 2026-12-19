<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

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
    #[Override]
    public function getColumnType(string $column): ColumnType
    {
        return ColumnType::Strict;
    }

    #[Override]
    public function getTable(): string
    {
        return "";
    }

    #[Override]
    public function getPrimaryKeys(): array
    {
        return [];
    }

    #[Override]
    public function getRelationshipNames(): array
    {
        return [];
    }

    #[Override]
    public function getRelationship(string $name): RelationshipInterface
    {
        return new HasOneRelationship(new DummyModel(), new DummyModel(), "", "");
    }

    #[Override]
    public function getId(array $record): mixed
    {
        return "";
    }

    #[Override]
    public function getHash(array $record): string
    {
        return "";
    }

    #[Override]
    public function getHashFromId(mixed $id): string
    {
        return "";
    }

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
