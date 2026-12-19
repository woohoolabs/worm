<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model;

use DomainException;
use NoDiscard;
use WoohooLabs\Larva\Query\Condition\ConditionBuilderInterface;
use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;

interface ModelInterface
{
    #[NoDiscard]
    public function getTable(): string;

    #[NoDiscard]
    public function getColumnType(string $column): ColumnType;

    /**
     * @return string[]
     */
    #[NoDiscard]
    public function getPrimaryKeys(): array;

    /**
     * @return string[]
     */
    #[NoDiscard]
    public function getRelationshipNames(): array;

    /**
     * @throws DomainException
     */
    #[NoDiscard]
    public function getRelationship(string $name): RelationshipInterface;

    /** @param array<string, mixed> $record */
    #[NoDiscard]
    public function getId(array $record): mixed;

    /** @param array<string, mixed> $record */
    #[NoDiscard]
    public function getHash(array $record): string;

    #[NoDiscard]
    public function getHashFromId(mixed $id): string;

    #[NoDiscard]
    public function createConditionBuilder(mixed $id): ConditionBuilderInterface;

    /** @param array<string, mixed> $entity */
    public function addRelationshipsToIdentityMap(IdentityMap $identityMap, array $entity): void;

    public function cascadeDelete(Persister $persister, mixed $id): void;
}
