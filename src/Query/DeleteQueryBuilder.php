<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Query;

use WoohooLabs\Larva\Query\Delete\DeleteQueryBuilder as LarvaDeleteQueryBuilder;
use WoohooLabs\Larva\Query\Delete\DeleteQueryBuilderInterface;
use WoohooLabs\Worm\Execution\QueryExecutor;
use WoohooLabs\Worm\Model\ModelInterface;

class DeleteQueryBuilder
{
    private LarvaDeleteQueryBuilder $queryBuilder;

    public function __construct(
        private readonly ModelInterface $model,
        private readonly QueryExecutor $executor
    ) {
        $this->queryBuilder = new LarvaDeleteQueryBuilder();
        $this->queryBuilder->from($model->getTable());
    }

    public function where(ConditionBuilder $where): DeleteQueryBuilder
    {
        $this->queryBuilder->where($where->getConditionBuilder());

        return $this;
    }

    public function addWhereGroup(ConditionBuilder $where): DeleteQueryBuilder
    {
        $this->queryBuilder->addWhereGroup($where->getConditionBuilder());

        return $this;
    }

    public function getQueryBuilder(): DeleteQueryBuilderInterface
    {
        return $this->queryBuilder;
    }

    public function execute(): bool
    {
        return $this->executor->delete($this->queryBuilder);
    }

    public function executeById(mixed $id): bool
    {
        $query = clone $this->queryBuilder;
        $query->addWhereGroup($this->model->createConditionBuilder($id));

        return $this->executor->delete($query);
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
