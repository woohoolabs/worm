<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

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
    public function fetchAll(string $sql, array $params = []): array
    {
        return [];
    }

    /**
     * @param array<mixed> $params
     * @return iterable<mixed>
     */
    public function fetch(string $sql, array $params = []): iterable
    {
        return [];
    }

    /** @param array<mixed> $params */
    public function fetchColumn(string $sql, array $params = []): mixed
    {
        return null;
    }

    /** @param array<mixed> $params */
    public function execute(string $sql, array $params = []): void
    {
        if ($this->writeResult === false) {
            throw new RuntimeException("Write failed.");
        }
    }

    public function tryExecute(string $sql, array $params = []): bool
    {
        return $this->writeResult;
    }

    public function executeStatement(string $sql, array $params = []): int
    {
        if ($this->writeResult === false) {
            throw new RuntimeException("Write failed.");
        }

        return 1;
    }

    public function getUpdateRowCountMode(): UpdateRowCountMode
    {
        return UpdateRowCountMode::ChangedRows;
    }

    public function fetchCurrentRows(SelectQueryBuilderInterface $query): array
    {
        return $query->fetchAll($this);
    }

    public function beginTransaction(): void
    {
    }

    public function commit(): void
    {
    }

    public function rollback(): void
    {
    }

    public function getLastInsertedId(?string $name = null): string
    {
        return "";
    }

    public function getColumnValueNormalizer(): ColumnValueNormalizerInterface
    {
        return new DefaultColumnValueNormalizer();
    }

    public function getDriver(): DriverInterface
    {
        return new MySqlDriver();
    }

    public function getLog(): array
    {
        return [];
    }
}
