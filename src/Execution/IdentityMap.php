<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Execution;

use LogicException;
use WeakMap;
use WoohooLabs\Worm\Model\KeyValue;
use WoohooLabs\Worm\Model\ModelInterface;

use function array_key_exists;
use function count;

/**
 * @phpstan-type RelatedIds array<array-key, mixed>
 * @phpstan-type IdentityEntry array{self::STATE_*, array<int, RelatedIds>, mixed}
 * @phpstan-type TableIdentities array{
 *     ids: array<array-key, IdentityEntry>,
 *     rels?: array<string, array{key: int, type: string}>
 * }
 */
class IdentityMap
{
    public const int STATE_NEW = 0;
    public const int STATE_MANAGED = 1;
    public const int STATE_DELETED = 2;

    /** @var array<string, TableIdentities> */
    private array $identityMap = [];

    /** @var array<string, array<string, array<string, array<string, array<int|string, array<string, mixed>>>>>> */
    private array $incoming = [];

    public function hasObject(string $type, string $hash): bool
    {
        return isset($this->identityMap[$type]["ids"][$hash][2]);
    }

    public function getObject(string $type, string $hash): mixed
    {
        return $this->identityMap[$type]["ids"][$hash][2] ?? null;
    }

    public function setObject(string $type, string $hash, ?object $object): ?object
    {
        $this->identityMap[$type]["ids"][$hash] ??= [self::STATE_NEW, [], null];

        return $this->identityMap[$type]["ids"][$hash][2] = $object;
    }

    /**
     * @param callable(): mixed $factory
     * @param array<string, mixed> $entity
     */
    public function createObject(ModelInterface $model, array $entity, callable $factory): mixed
    {
        $type = $model->getTable();
        $hash = $model->getHash($entity);

        if ($hash === "") {
            return $factory();
        }

        $this->observeRecord($type, $hash, $entity);
        $object = $this->createObjectFromHash($type, $hash, $factory);

        $model->addRelationshipsToIdentityMap($this, $entity);

        return $object;
    }

    /**
     * @param callable(): mixed $factory
     */
    public function createObjectFromHash(string $type, string $hash, callable $factory): mixed
    {
        if ($hash === "") {
            return $factory();
        }

        $object = $this->getObject($type, $hash) ?? $this->runFactory($type, $hash, $factory);
        $this->addIdentity($type, $hash, $object);

        return $object;
    }

    public function hasIdentity(string $type, string $hash): bool
    {
        return isset($this->identityMap[$type]["ids"][$hash]);
    }

    public function addIdentity(string $type, string $hash, mixed $object = null): void
    {
        $this->identityMap[$type]["ids"][$hash] ??= [self::STATE_MANAGED, [], null];
        $this->identityMap[$type]["ids"][$hash][0] = self::STATE_MANAGED;
        $this->identityMap[$type]["ids"][$hash][2] ??= $object;
    }

    /** @return self::STATE_* */
    public function getState(string $type, string $hash): int
    {
        return $this->identityMap[$type]["ids"][$hash][0] ?? self::STATE_NEW;
    }

    /** @param self::STATE_* $state */
    public function setState(string $type, string $hash, int $state): void
    {
        if ($state === self::STATE_DELETED) {
            $this->removeIdentity($type, $hash);
            $this->identityMap[$type]["ids"][$hash] = [self::STATE_DELETED, [], null];

            return;
        }

        $this->identityMap[$type]["ids"][$hash] ??= [self::STATE_NEW, [], null];
        $this->identityMap[$type]["ids"][$hash][0] = $state;
    }

    public function removeIdentity(string $type, string $hash): void
    {
        foreach ($this->incoming[$type][$hash] ?? [] as $ownerType => $relationships) {
            foreach ($relationships as $relationship => $owners) {
                foreach ($owners as $ownerHash => $_) {
                    $this->removeRelatedIdentity($ownerType, (string) $ownerHash, $relationship, $hash);
                }
            }
        }

        foreach ($this->identityMap[$type]["rels"] ?? [] as $relationship => $definition) {
            foreach ($this->getRelatedIds($type, $hash, $relationship) as $relatedHash => $_) {
                $this->removeRelatedIdentity($type, $hash, $relationship, (string) $relatedHash);
            }
        }

        unset($this->identityMap[$type]["ids"][$hash], $this->incoming[$type][$hash]);
    }

    public function hasRelatedIdentity(string $type, string $hash, string $relationship, string $relatedHash): bool
    {
        $relatedIds = $this->getRelatedIds($type, $hash, $relationship);

        return array_key_exists($relatedHash, $relatedIds);
    }

    /** @return RelatedIds */
    public function getRelatedIds(string $type, string $hash, string $relationship): array
    {
        $relationshipKey = $this->getRelationshipKey($type, $relationship);
        if ($relationshipKey === null) {
            return [];
        }

        return $this->identityMap[$type]["ids"][$hash][1][$relationshipKey] ?? [];
    }

    /** @param array<string, mixed> $ownerKey */
    public function addRelatedIdentity(
        string $type,
        string $hash,
        string $relationship,
        string $relatedType,
        string $relatedHash,
        mixed $relatedId,
        array $ownerKey = []
    ): void {
        $this->addIdentity($type, $hash);

        $relationshipKey = $this->getRelationshipKey($type, $relationship);
        if ($relationshipKey === null) {
            $relationshipKey = $this->setRelationship($type, $relationship, $relatedType);
        }

        if ($ownerKey !== []) {
            $this->observeRecord($relatedType, $relatedHash, $ownerKey);
        }
        $this->incoming[$relatedType][$relatedHash][$type][$relationship][$hash] = $ownerKey;
        $this->identityMap[$type]["ids"][$hash][1][$relationshipKey][$relatedHash] = $relatedId;
    }

    public function removeRelatedIdentity(string $type, string $hash, string $relationship, string $relatedHash): void
    {
        if ($this->hasIdentity($type, $hash) === false) {
            return;
        }

        $definition = $this->identityMap[$type]["rels"][$relationship] ?? null;
        if ($definition === null) {
            return;
        }

        $relationshipKey = $definition["key"];
        $relatedType = $definition["type"];
        unset(
            $this->identityMap[$type]["ids"][$hash][1][$relationshipKey][$relatedHash],
            $this->incoming[$relatedType][$relatedHash][$type][$relationship][$hash]
        );
    }

    public function clear(): void
    {
        $this->identityMap = [];
        $this->incoming = [];
    }

    /** @return array<string, TableIdentities> */
    public function getMap(): array
    {
        return $this->identityMap;
    }

    /** @param array<string, mixed> $record */
    public function observeRecord(string $type, string $hash, array $record): void
    {
        foreach ($this->incoming[$type][$hash] ?? [] as $ownerType => $relationships) {
            foreach ($relationships as $relationship => $owners) {
                foreach ($owners as $ownerHash => $ownerKey) {
                    if ($this->ownerKeyChanged($ownerKey, $record)) {
                        $this->removeRelatedIdentity($ownerType, (string) $ownerHash, $relationship, $hash);
                    }
                }
            }
        }
    }

    public function restore(self $snapshot): void
    {
        $this->identityMap = $snapshot->identityMap;
        $this->incoming = $snapshot->incoming;
    }

    /**
     * @param callable(): mixed $factory
     */
    private function runFactory(string $type, string $hash, callable $factory): mixed
    {
        /** @var WeakMap<self, array<string, array<string, true>>> $activeByMap */
        static $activeByMap = new WeakMap();

        $activeByMap[$this] ??= [];
        $activeIdentities = &$activeByMap[$this];
        if (isset($activeIdentities[$type][$hash])) {
            throw new LogicException("The factory for table '$type' is already running for identity '$hash'.");
        }

        $activeIdentities[$type][$hash] = true;
        try {
            return $factory();
        } finally {
            unset($activeIdentities[$type][$hash]);
            if (($activeIdentities[$type] ?? []) === []) {
                unset($activeIdentities[$type]);
            }
        }
    }

    /**
     * @param array<string, mixed> $ownerKey
     * @param array<string, mixed> $record
     */
    private function ownerKeyChanged(array $ownerKey, array $record): bool
    {
        foreach ($ownerKey as $column => $previous) {
            if (array_key_exists($column, $record)) {
                if (KeyValue::normalize($record[$column]) !== KeyValue::normalize($previous)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function getRelationshipKey(string $type, string $relationship): ?int
    {
        return $this->identityMap[$type]["rels"][$relationship]["key"] ?? null;
    }

    private function setRelationship(string $type, string $relationship, string $relatedType): int
    {
        $key = count($this->identityMap[$type]["rels"] ?? []);

        $this->identityMap[$type]["rels"][$relationship] = [
            "key" => $key,
            "type" => $relatedType,
        ];

        return $key;
    }
}
