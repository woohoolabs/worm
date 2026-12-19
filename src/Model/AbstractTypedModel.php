<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model;

use Override;
use WoohooLabs\Larva\Type\ColumnType;

abstract class AbstractTypedModel extends AbstractModel
{
    /** @var array<string, ColumnType> */
    private readonly array $columnTypes;

    /** @return array<string, ColumnType> */
    abstract protected function getColumnTypes(): array;

    public function __construct()
    {
        parent::__construct();

        $this->columnTypes = $this->getColumnTypes();
    }

    #[Override]
    public function getColumnType(string $column): ColumnType
    {
        return $this->columnTypes[$column] ?? ColumnType::Strict;
    }
}
