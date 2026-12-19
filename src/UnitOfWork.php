<?php

declare(strict_types=1);

namespace WoohooLabs\Worm;

use Closure;
use LogicException;
use WoohooLabs\Worm\Model\ModelInterface;

final class UnitOfWork
{
    /** @var list<Closure(Worm): void>|null */
    private ?array $operations = [];

    public function __construct(
        private readonly Worm $worm
    ) {
    }

    private function __clone()
    {
    }

    /** @param array<string, mixed> $record */
    public function save(ModelInterface $model, array $record, ?object $entity = null, bool $trackChanges = true): void
    {
        $this->queue(static fn (Worm $worm) => $worm->save($model, $record, $entity, $trackChanges));
    }

    /**
     * @param array<object|null> $relatedEntities
     * @param array<string, mixed> $record
     * @param array<array<string, mixed>> $relatedRecords
     */
    public function saveRelatedEntities(
        ModelInterface $model,
        string $relationship,
        array $record,
        array $relatedRecords,
        array $relatedEntities = [],
        bool $trackChanges = true
    ): void {
        $this->queue(static fn (Worm $worm) => $worm->saveRelatedEntities($model, $relationship, $record, $relatedRecords, $relatedEntities, $trackChanges));
    }

    /** @param array<string, mixed> $record */
    public function updateVersioned(
        ModelInterface $model,
        array $record,
        int $expectedVersion,
        string $versionColumn = "version",
        ?object $entity = null,
        bool $trackChanges = true
    ): void {
        $this->queue(static fn (Worm $worm) => $worm->updateVersioned($model, $record, $expectedVersion, $versionColumn, $entity, $trackChanges));
    }

    public function deleteVersioned(ModelInterface $model, mixed $id, int $expectedVersion, string $versionColumn = "version"): void
    {
        $this->queue(static fn (Worm $worm) => $worm->deleteVersioned($model, $id, $expectedVersion, $versionColumn));
    }

    public function delete(ModelInterface $model, mixed $id): void
    {
        $this->queue(static fn (Worm $worm) => $worm->delete($model, $id));
    }

    /**
     * Queue a persistence operation to run on this Worm instance during flush, in registration order.
     * Throwing aborts the remaining operations and rolls the transaction back.
     *
     * @param Closure(Worm): void $operation
     * @param list<string>|null $affectedTables Tables written outside Worm, null for all or [] for none.
     */
    public function enqueue(Closure $operation, ?array $affectedTables = null): void
    {
        $this->queue(static function (Worm $worm) use ($operation, $affectedTables): void {
            $operation($worm);
            $map = $worm->getIdentityMap();
            if ($affectedTables === null) {
                $map->invalidate();

                return;
            }

            foreach ($affectedTables as $table) {
                $map->invalidate($table);
            }
        });
    }

    /** @param Closure(Worm): void $operation */
    private function queue(Closure $operation): void
    {
        $this->ensureOpen();
        $this->operations[] = $operation;
    }

    public function flush(): void
    {
        $this->ensureOpen();
        $operations = $this->operations;
        $this->operations = null;
        if ($operations === []) {
            return;
        }

        $this->worm->transaction(function () use ($operations): void {
            foreach ($operations as $operation) {
                $operation($this->worm);
            }
        });
    }

    /** @phpstan-assert !null $this->operations */
    private function ensureOpen(): void
    {
        if ($this->operations === null) {
            throw new LogicException("This unit of work has already been flushed.");
        }
    }
}
