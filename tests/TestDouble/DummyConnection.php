<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Driver\DriverInterface;
use WoohooLabs\Larva\Driver\MySql\MySqlDriver;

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
    public function execute(string $sql, array $params = []): bool
    {
        return $this->writeResult;
    }

    public function beginTransaction(): bool
    {
        return true;
    }

    public function commit(): bool
    {
        return true;
    }

    public function rollback(): bool
    {
        return true;
    }

    public function getLastInsertedId(?string $name = null): string
    {
        return "";
    }

    public function getDriver(): DriverInterface
    {
        return new MySqlDriver();
    }

    /** @return array<mixed> */
    public function getLog(): array
    {
        return [];
    }
}
