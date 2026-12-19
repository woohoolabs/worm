<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model;

use DomainException;
use InvalidArgumentException;
use NoDiscard;
use Override;
use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Larva\Query\Condition\ConditionBuilderInterface;
use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Execution\Persister;
use WoohooLabs\Worm\Model\Relationship\BelongsToManyRelationship;
use WoohooLabs\Worm\Model\Relationship\BelongsToOneRelationship;
use WoohooLabs\Worm\Model\Relationship\HasManyRelationship;
use WoohooLabs\Worm\Model\Relationship\HasManyThroughRelationship;
use WoohooLabs\Worm\Model\Relationship\HasOneRelationship;
use WoohooLabs\Worm\Model\Relationship\RelationshipBuilderInterface;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;

use function array_key_exists;
use function array_keys;
use function array_values;
use function count;
use function get_object_vars;
use function is_array;
use function is_callable;
use function reset;
use function strlen;

abstract class AbstractModel implements ModelInterface
{
    /** @var array<string, RelationshipInterface|callable(): RelationshipInterface> */
    private array $relationships = [];

    /**
     * @return array<string, callable(): RelationshipInterface>
     */
    #[NoDiscard]
    abstract protected function getRelationships(): array;

    public function __construct()
    {
        $variables = get_object_vars($this);

        foreach ($variables as $variable => $value) {
            if ($value !== null) {
                continue;
            }

            $this->$variable = $variable;
        }

        $this->relationships = $this->getRelationships();
    }

    #[NoDiscard]
    #[Override]
    public function getColumnType(string $column): ColumnType
    {
        return ColumnType::Strict;
    }

    /**
     * @return string[]
     */
    #[NoDiscard]
    #[Override]
    public function getRelationshipNames(): array
    {
        return array_keys($this->relationships);
    }

    #[NoDiscard]
    #[Override]
    public function getRelationship(string $name): RelationshipInterface
    {
        if (array_key_exists($name, $this->relationships) === false) {
            throw new DomainException("Relationship '$name' does not exist!");
        }

        if (is_callable($this->relationships[$name])) {
            $this->relationships[$name] = $this->relationships[$name]();
        }

        return $this->relationships[$name];
    }

    #[NoDiscard]
    #[Override]
    public function getId(array $record): mixed
    {
        $primaryKeys = $this->getPrimaryKeys();

        // Simple primary key
        if (count($primaryKeys) === 1) {
            return $record[reset($primaryKeys)] ?? null;
        }

        // Composite primary key
        $id = [];
        foreach ($primaryKeys as $primaryKey) {
            if (!isset($record[$primaryKey])) {
                return null;
            }

            $id[$primaryKey] = $record[$primaryKey];
        }

        return $id;
    }

    #[NoDiscard]
    #[Override]
    public function getHash(array $record): string
    {
        return $this->getHashFromId($this->getId($record));
    }

    #[NoDiscard]
    #[Override]
    public function getHashFromId(mixed $id): string
    {
        $keys = $this->getPrimaryKeys();
        if (count($keys) === 1) {
            $value = is_array($id) ? ($id[reset($keys)] ?? null) : $id;

            $part = KeyValue::normalize($value);

            return $part === null ? "" : $part . ".";
        }
        if (!is_array($id)) {
            return "";
        }

        $hash = "";
        foreach ($keys as $key) {
            $part = KeyValue::normalize($id[$key] ?? null);
            if ($part === null) {
                return "";
            }

            $hash .= strlen($part) . ":" . $part;
        }

        return $hash;
    }

    #[NoDiscard]
    #[Override]
    public function createConditionBuilder(mixed $id): ConditionBuilderInterface
    {
        $primaryKeys = $this->getPrimaryKeys();

        if ($this->getHashFromId($id) === "") {
            throw new InvalidArgumentException("A complete primary key is required.");
        }

        $conditionBuilder = ConditionBuilder::create();
        foreach (array_values($primaryKeys) as $k => $primaryKey) {
            if ($k !== 0) {
                $conditionBuilder->and();
            }
            $value = is_array($id) ? ($id[$primaryKey] ?? null) : $id;
            if ($value === null) {
                throw new InvalidArgumentException("A complete primary key is required.");
            }

            $conditionBuilder->columnToValue($primaryKey, "=", $value);
        }

        return $conditionBuilder;
    }

    #[Override]
    public function addRelationshipsToIdentityMap(IdentityMap $identityMap, array $entity): void
    {
        $relationshipNames = $this->getRelationshipNames();
        foreach ($relationshipNames as $relationshipName) {
            if (!isset($entity[$relationshipName])) {
                continue;
            }

            $relationship = $this->getRelationship($relationshipName);
            $relationship->addRelationshipToIdentityMap($identityMap, $relationshipName, $entity);
        }
    }

    #[Override]
    public function cascadeDelete(Persister $persister, mixed $id): void
    {
        foreach ($this->getRelationshipNames() as $relationshipName) {
            $relationship = $this->getRelationship($relationshipName);
            $relationship->cascadeDelete($persister, $relationshipName, $id);
        }
    }

    #[NoDiscard]
    protected function belongsToOne(
        ModelInterface $relatedModel,
        string $foreignKey,
        string $referencedKey,
        bool $isCascadedDelete = false
    ): RelationshipBuilderInterface {
        return new BelongsToOneRelationship($this, $relatedModel, $foreignKey, $referencedKey, $isCascadedDelete);
    }

    #[NoDiscard]
    protected function belongsToMany(
        ModelInterface $relatedModel,
        string $foreignKey,
        string $referencedKey,
        bool $isCascadedDelete = false
    ): RelationshipBuilderInterface {
        return new BelongsToManyRelationship($this, $relatedModel, $foreignKey, $referencedKey, $isCascadedDelete);
    }

    #[NoDiscard]
    protected function hasOne(
        ModelInterface $relatedModel,
        string $foreignKey,
        string $referencedKey,
        bool $isCascadedDelete = false
    ): RelationshipBuilderInterface {
        return new HasOneRelationship($this, $relatedModel, $foreignKey, $referencedKey, $isCascadedDelete);
    }

    #[NoDiscard]
    protected function hasMany(
        ModelInterface $relatedModel,
        string $foreignKey,
        string $referencedKey,
        bool $isCascadedDelete = false
    ): RelationshipBuilderInterface {
        return new HasManyRelationship($this, $relatedModel, $foreignKey, $referencedKey, $isCascadedDelete);
    }

    #[NoDiscard]
    protected function hasManyThrough(
        string $referencedKey1,
        ModelInterface $junctionModel,
        string $foreignKey1,
        string $foreignKey2,
        ModelInterface $referencedModel,
        string $referencedKey2,
        bool $isCascadedDelete = false
    ): RelationshipBuilderInterface {
        return new HasManyThroughRelationship(
            $this,
            $referencedKey1,
            $junctionModel,
            $foreignKey1,
            $foreignKey2,
            $referencedModel,
            $referencedKey2,
            $isCascadedDelete
        );
    }
}
