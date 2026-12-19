<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Execution;

use LogicException;
use NoDiscard;
use WeakMap;
use WoohooLabs\Larva\Type\ColumnValueNormalizerInterface;
use WoohooLabs\Larva\Type\DefaultColumnValueNormalizer;
use WoohooLabs\Worm\Model\KeyValue;
use WoohooLabs\Worm\Model\ModelInterface;

use function array_key_exists;
use function array_keys;
use function count;
use function is_scalar;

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
    public const int STATE_UNKNOWN = 3;

    /** @var array<string, TableIdentities> */
    private array $identityMap = [];

    /** @var array<string, array<string, array<string, array<string, array<int|string, array<string, mixed>>>>>> */
    private array $incoming = [];

    /** @var array<string, array<string, array<string, scalar|null>>> */
    private array $snapshots = [];

    public function __construct(
        private readonly bool $trackChanges = false,
        private readonly ColumnValueNormalizerInterface $columnValueNormalizer = new DefaultColumnValueNormalizer()
    ) {
    }

    /** @internal */
    #[NoDiscard]
    public function tracksChanges(): bool
    {
        return $this->trackChanges;
    }

    /**
     * Keep values separate from the managed object, which can mutate in place.
     * Copy by value to break PHP references. Never retain expressions or nested rows.
     *
     * @internal
     *
     * @param array<string, mixed> $record
     */
    public function rememberRecord(string $type, string $hash, array $record, bool $trackChanges = true): void
    {
        if ($this->trackChanges === false || $hash === "") {
            return;
        }
        if ($trackChanges === false) {
            unset($this->snapshots[$type][$hash]);

            return;
        }

        $snapshot = [];
        foreach ($record as $column => $value) {
            if ($value === null || is_scalar($value)) {
                $snapshot[$column] = $value;
            }
        }
        $this->snapshots[$type][$hash] = $snapshot;
    }

    /**
     * @internal
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    #[NoDiscard]
    public function getChangedColumns(
        ModelInterface $model,
        string $hash,
        array $record,
        ?string $versionColumn = null,
        ?int $expectedVersion = null,
        bool $trackChanges = true
    ): array {
        if ($this->trackChanges === false || $trackChanges === false) {
            return $record;
        }

        $original = $this->getSnapshot($model->getTable(), $hash, $versionColumn, $expectedVersion);
        if ($original === null) {
            return $record;
        }

        foreach ($model->getPrimaryKeys() as $key) {
            unset($record[$key]);
        }

        foreach ($record as $column => $value) {
            if ($column === $versionColumn || array_key_exists($column, $original) === false) {
                continue;
            }

            if ($this->columnValueNormalizer->isEquivalent($model->getColumnType($column), $original[$column], $value)) {
                unset($record[$column]);
            }
        }

        return $record;
    }

    /**
     * @internal
     *
     * @param array<string, mixed> $record
     */
    public function acceptUpdate(
        string $type,
        string $hash,
        array $record,
        ?string $versionColumn = null,
        ?int $expectedVersion = null,
        bool $trackChanges = true
    ): void {
        if ($this->trackChanges === false) {
            return;
        }
        if ($trackChanges === false) {
            unset($this->snapshots[$type][$hash]);

            return;
        }

        // Preserve known columns omitted by a partial write only within the same revision.
        $previous = $this->getSnapshot($type, $hash, $versionColumn, $expectedVersion);
        $this->rememberRecord($type, $hash, $record + ($previous ?? []));
    }

    /** @return array<string, scalar|null>|null */
    #[NoDiscard]
    private function getSnapshot(string $type, string $hash, ?string $versionColumn, ?int $expectedVersion): ?array
    {
        $snapshot = $this->snapshots[$type][$hash] ?? null;
        if ($versionColumn !== null && ($expectedVersion === null || ($snapshot[$versionColumn] ?? null) !== $expectedVersion)) {
            return null;
        }

        return $snapshot;
    }

    /** Discard comparison values without forgetting the identities or objects. */
    public function forgetSnapshots(?string $table = null): void
    {
        if ($table === null) {
            $this->snapshots = [];
        } else {
            unset($this->snapshots[$table]);
        }
    }

    /** Invalidate rows affected by external SQL without mistaking them for new records. */
    public function invalidate(?string $table = null): void
    {
        $this->forgetSnapshots($table);
        foreach ($table === null ? array_keys($this->identityMap) : [$table] as $type) {
            foreach ($this->identityMap[$type]["ids"] ?? [] as $hash => $entry) {
                if ($entry[0] === self::STATE_MANAGED) {
                    $this->setState($type, (string) $hash, self::STATE_UNKNOWN);
                }
            }
        }
    }

    #[NoDiscard]
    public function hasObject(string $type, string $hash): bool
    {
        return isset($this->identityMap[$type]["ids"][$hash][2]);
    }

    #[NoDiscard]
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
    #[NoDiscard]
    public function createObject(ModelInterface $model, array $entity, callable $factory): mixed
    {
        $type = $model->getTable();
        $hash = $model->getHash($entity);

        if ($hash === "") {
            return $factory();
        }

        $object = $this->createObjectFromHash($type, $hash, $factory);
        if ($this->getState($type, $hash) === self::STATE_MANAGED) {
            $this->observeRecord($type, $hash, $entity);
            $model->addRelationshipsToIdentityMap($this, $entity);
        }

        return $object;
    }

    /**
     * @param callable(): mixed $factory
     */
    #[NoDiscard]
    public function createObjectFromHash(string $type, string $hash, callable $factory): mixed
    {
        if ($hash === "") {
            return $factory();
        }

        // A factory can be called with a row fetched before a bulk write.
        if ($this->getState($type, $hash) === self::STATE_UNKNOWN) {
            return $this->runFactory($type, $hash, $factory);
        }

        $object = $this->getObject($type, $hash) ?? $this->runFactory($type, $hash, $factory);
        $this->addIdentity($type, $hash, $object);

        return $object;
    }

    #[NoDiscard]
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
    #[NoDiscard]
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
        if ($state === self::STATE_UNKNOWN) {
            unset($this->snapshots[$type][$hash]);
            $this->identityMap[$type]["ids"][$hash][2] = null;
        }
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

        unset($this->identityMap[$type]["ids"][$hash], $this->incoming[$type][$hash], $this->snapshots[$type][$hash]);
    }

    #[NoDiscard]
    public function hasRelatedIdentity(string $type, string $hash, string $relationship, string $relatedHash): bool
    {
        $relatedIds = $this->getRelatedIds($type, $hash, $relationship);

        return array_key_exists($relatedHash, $relatedIds);
    }

    /** @return RelatedIds */
    #[NoDiscard]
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
        if ($this->getState($type, $hash) !== self::STATE_UNKNOWN) {
            $this->addIdentity($type, $hash);
        }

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
        $this->forgetSnapshots();
    }

    /** @return array<string, TableIdentities> */
    #[NoDiscard]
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
        $this->snapshots = $snapshot->snapshots;

        // The transaction snapshot shares object references with the caller.
        foreach ($this->identityMap as $type => $table) {
            foreach ($table["ids"] as $hash => $entry) {
                if ($entry[2] !== null) {
                    $this->setObject($type, (string) $hash, null);
                }
            }
        }
    }

    /**
     * @param callable(): mixed $factory
     */
    #[NoDiscard]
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
    #[NoDiscard]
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

    #[NoDiscard]
    private function getRelationshipKey(string $type, string $relationship): ?int
    {
        return $this->identityMap[$type]["rels"][$relationship]["key"] ?? null;
    }

    #[NoDiscard]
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
