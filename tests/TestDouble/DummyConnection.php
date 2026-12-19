<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

use NoDiscard;
use Override;
use RuntimeException;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Connection\UpdateRowCountMode;
use WoohooLabs\Larva\Driver\DriverInterface;
use WoohooLabs\Larva\Driver\MySql\MySqlDriver;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Larva\Type\ColumnValueNormalizerInterface;
use WoohooLabs\Larva\Type\DefaultColumnValueNormalizer;

class DummyConnection implements ConnectionInterface
{
    public function __construct(
        private readonly bool $writeResult = false
    ) {
    }

    /**
     * @param array<mixed> $params
     * @return array<array<string, mixed>>
     */
    #[NoDiscard]
    #[Override]
    public function fetchAll(string $sql, array $params = []): array
    {
        return [];
    }

    /**
     * @param array<mixed> $params
     * @return iterable<mixed>
     */
    #[NoDiscard]
    #[Override]
    public function fetch(string $sql, array $params = []): iterable
    {
        return [];
    }

    /** @param array<mixed> $params */
    #[NoDiscard]
    #[Override]
    public function fetchColumn(string $sql, array $params = []): mixed
    {
        return null;
    }

    /** @param array<mixed> $params */
    #[Override]
    public function execute(string $sql, array $params = []): void
    {
        if ($this->writeResult === false) {
            throw new RuntimeException("Write failed.");
        }
    }

    #[NoDiscard]
    #[Override]
    public function tryExecute(string $sql, array $params = []): bool
    {
        return $this->writeResult;
    }

    #[NoDiscard]
    #[Override]
    public function executeStatement(string $sql, array $params = []): int
    {
        if ($this->writeResult === false) {
            throw new RuntimeException("Write failed.");
        }

        return 1;
    }

    #[NoDiscard]
    #[Override]
    public function getUpdateRowCountMode(): UpdateRowCountMode
    {
        return UpdateRowCountMode::ChangedRows;
    }

    #[NoDiscard]
    #[Override]
    public function fetchCurrentRows(SelectQueryBuilderInterface $query): array
    {
        return $query->fetchAll($this);
    }

    #[Override]
    public function beginTransaction(): void
    {
    }

    #[Override]
    public function commit(): void
    {
    }

    #[Override]
    public function rollback(): void
    {
    }

    #[NoDiscard]
    #[Override]
    public function getLastInsertedId(?string $name = null): string
    {
        return "";
    }

    #[NoDiscard]
    #[Override]
    public function getColumnValueNormalizer(): ColumnValueNormalizerInterface
    {
        return new DefaultColumnValueNormalizer();
    }

    #[NoDiscard]
    #[Override]
    public function getDriver(): DriverInterface
    {
        return new MySqlDriver();
    }

    #[NoDiscard]
    #[Override]
    public function getLog(): array
    {
        return [];
    }
}
