<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model;

use DomainException;
use WoohooLabs\Larva\Query\Condition\ConditionBuilderInterface;
use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;

interface ModelInterface
{
    public function getTable(): string;

    public function getColumnType(string $column): ColumnType;

    /**
     * @return string[]
     */
    public function getPrimaryKeys(): array;

    /**
     * @return string[]
     */
    public function getRelationshipNames(): array;

    /**
     * @throws DomainException
     */
    public function getRelationship(string $name): RelationshipInterface;

    /** @param array<string, mixed> $record */
    public function getId(array $record): mixed;

    /** @param array<string, mixed> $record */
    public function getHash(array $record): string;

    public function getHashFromId(mixed $id): string;

    public function createConditionBuilder(mixed $id): ConditionBuilderInterface;

    /** @param array<string, mixed> $entity */
    public function addRelationshipsToIdentityMap(IdentityMap $identityMap, array $entity): void;

    public function cascadeDelete(Persister $persister, mixed $id): void;
}
