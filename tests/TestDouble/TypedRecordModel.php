<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Worm\Model\AbstractTypedModel;

final class TypedRecordModel extends AbstractTypedModel
{
    /** @param array<string, ColumnType> $types */
    public function __construct(
        private readonly string $table,
        private readonly array $types
    ) {
        parent::__construct();
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function getPrimaryKeys(): array
    {
        return ["id"];
    }

    protected function getRelationships(): array
    {
        return [];
    }

    protected function getColumnTypes(): array
    {
        return $this->types;
    }
}
