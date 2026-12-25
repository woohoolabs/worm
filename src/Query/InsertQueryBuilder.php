<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Query;

use NoDiscard;
use WoohooLabs\Larva\Query\Insert\InsertQueryBuilder as LarvaInsertQueryBuilder;
use WoohooLabs\Larva\Query\Insert\InsertQueryBuilderInterface;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\QueryExecutor;
use WoohooLabs\Worm\Model\ModelInterface;

use function array_key_exists;
use function array_keys;
use function array_values;

class InsertQueryBuilder
{
    private LarvaInsertQueryBuilder $queryBuilder;

    public function __construct(
        ModelInterface $model,
        private readonly QueryExecutor $executor
    ) {
        $this->queryBuilder = new LarvaInsertQueryBuilder();
        $this->queryBuilder->into($model->getTable());
    }

    /** @param array<string, mixed> $fields */
    public function fields(array $fields): InsertQueryBuilder
    {
        $columns = array_keys($fields);
        $values = array_values($fields);

        $this->queryBuilder->columns($columns);
        $this->queryBuilder->values($values);

        return $this;
    }

    /** @param array<array<string, mixed>> $fields */
    public function multipleFields(array $fields): InsertQueryBuilder
    {
        if ($fields  === [] || array_key_exists(0, $fields) === false) {
            return $this;
        }

        $columns = array_keys($fields[0]);

        $values = [];
        foreach ($fields as $record) {
            $values[] = array_values($record);
        }

        $this->queryBuilder->columns($columns);
        $this->queryBuilder->multipleValues($values);

        return $this;
    }

    public function valuesAlias(string $alias): InsertQueryBuilder
    {
        $this->queryBuilder->valuesAlias($alias);

        return $this;
    }

    /** @param array<string, mixed> $values */
    public function onDuplicateKeyUpdate(array $values): InsertQueryBuilder
    {
        $this->queryBuilder->onDuplicateKeyUpdate($values);

        return $this;
    }

    /**
     * @param literal-string $expression
     * @param array<mixed> $params
     */
    public function onDuplicateKeyUpdateExpression(string $column, string $expression, array $params = []): InsertQueryBuilder
    {
        $this->queryBuilder->onDuplicateKeyUpdateExpression($column, $expression, $params);

        return $this;
    }

    public function select(SelectQueryBuilderInterface $select): InsertQueryBuilder
    {
        $this->queryBuilder->select($select);

        return $this;
    }

    public function getQueryBuilder(): InsertQueryBuilderInterface
    {
        return $this->queryBuilder;
    }

    public function execute(): void
    {
        $this->executor->execute($this->queryBuilder);
    }

    #[NoDiscard]
    public function tryExecute(): bool
    {
        return $this->executor->tryExecute($this->queryBuilder);
    }

    #[NoDiscard]
    public function executeStatement(): int
    {
        return $this->executor->executeStatement($this->queryBuilder);
    }

    public function getSql(): string
    {
        return $this->executor->getSql($this->queryBuilder);
    }

    /** @return array<mixed> */
    public function getParams(): array
    {
        return $this->executor->getParams($this->queryBuilder);
    }

    public function __clone(): void
    {
        $this->queryBuilder = clone $this->queryBuilder;
    }
}
