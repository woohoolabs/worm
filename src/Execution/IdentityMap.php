<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Execution;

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
     */
    public function createObject(ModelInterface $model, array $entity, callable $factory): mixed
    {
        $type = $model->getTable();
        $hash = $model->getHash($entity);

        if ($hash === "") {
            return $factory();
        }

        $object = $this->createObjectFromHash($type, $hash, $factory);

        $model->addRelationshipsToIdentityMap($this, $entity);

        return $object;
    }

    /**
     * @param callable(): mixed $factory
     */
    public function createObjectFromHash(string $type, string $hash, callable $factory): mixed
    {
        $object = $this->getObject($type, $hash);
        if ($object !== null) {
            return $object;
        }

        $object = $factory();
        $this->addIdentity($type, $hash, $object);

        return $object;
    }

    public function hasIdentity(string $type, string $hash): bool
    {
        return isset($this->identityMap[$type]["ids"][$hash]);
    }

    public function addIdentity(string $type, string $hash, mixed $object = null): void
    {
        if ($this->getState($type, $hash) === self::STATE_MANAGED) {
            $this->identityMap[$type]["ids"][$hash][2] ??= $object;

            return;
        }

        $this->identityMap[$type]["ids"][$hash] = [self::STATE_MANAGED, [], $object];
    }

    /** @return self::STATE_* */
    public function getState(string $type, string $hash): int
    {
        if ($this->hasIdentity($type, $hash) === false) {
            return self::STATE_NEW;
        }

        return $this->identityMap[$type]["ids"][$hash][0];
    }

    /** @param self::STATE_* $state */
    public function setState(string $type, string $hash, int $state): void
    {
        $this->identityMap[$type]["ids"][$hash] ??= [self::STATE_NEW, [], null];
        if ($state === self::STATE_DELETED) {
            $this->removeIdentity($type, $hash);
            $this->identityMap[$type]["ids"][$hash] = [self::STATE_DELETED, [], null];

            return;
        }

        $this->identityMap[$type]["ids"][$hash][0] = $state;
    }

    public function removeIdentity(string $type, string $hash): void
    {
        unset($this->identityMap[$type]["ids"][$hash]);

        foreach ($this->identityMap as $ownerType => $owners) {
            foreach ($owners["rels"] ?? [] as $relationship) {
                if ($relationship["type"] !== $type) {
                    continue;
                }

                $key = $relationship["key"];
                foreach ($owners["ids"] as $ownerHash => $entry) {
                    if (isset($entry[1][$key][$hash])) {
                        unset($this->identityMap[$ownerType]["ids"][$ownerHash][1][$key][$hash]);
                    }
                }
            }
        }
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

    public function addRelatedIdentity(
        string $type,
        string $hash,
        string $relationship,
        string $relatedType,
        string $relatedHash,
        mixed $relatedId
    ): void {
        $this->addIdentity($type, $hash);

        $relationshipKey = $this->getRelationshipKey($type, $relationship);
        if ($relationshipKey === null) {
            $relationshipKey = $this->setRelationship($type, $relationship, $relatedType);
        }

        $this->identityMap[$type]["ids"][$hash][1][$relationshipKey][$relatedHash] = $relatedId;
    }

    public function removeRelatedIdentity(string $type, string $hash, string $relationship, string $relatedHash): void
    {
        if ($this->hasIdentity($type, $hash) === false) {
            return;
        }

        $relationshipKey = $this->getRelationshipKey($type, $relationship);
        if ($relationshipKey === null) {
            return;
        }

        unset($this->identityMap[$type]["ids"][$hash][1][$relationshipKey][$relatedHash]);
    }

    /** @return array<string, TableIdentities> */
    public function getMap(): array
    {
        return $this->identityMap;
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

    public function removePreviousOwner(string $type, string $ownerHash, string $relationship, string $relatedHash): void
    {
        $key = $this->getRelationshipKey($type, $relationship);
        if ($key === null) {
            return;
        }

        foreach ($this->identityMap[$type]["ids"] as $hash => $entry) {
            if ((string) $hash !== $ownerHash && isset($entry[1][$key][$relatedHash])) {
                unset($this->identityMap[$type]["ids"][$hash][1][$key][$relatedHash]);
            }
        }
    }

    public function restore(self $snapshot): void
    {
        $this->identityMap = $snapshot->identityMap;
    }
}
