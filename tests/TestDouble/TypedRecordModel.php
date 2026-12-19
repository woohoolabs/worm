<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

use NoDiscard;
use Override;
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

    #[NoDiscard]
    #[Override]
    public function getTable(): string
    {
        return $this->table;
    }

    #[NoDiscard]
    #[Override]
    public function getPrimaryKeys(): array
    {
        return ["id"];
    }

    #[NoDiscard]
    #[Override]
    protected function getRelationships(): array
    {
        return [];
    }

    #[NoDiscard]
    #[Override]
    protected function getColumnTypes(): array
    {
        return $this->types;
    }
}
