<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Query;

use NoDiscard;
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

    #[NoDiscard]
    public function getQueryBuilder(): DeleteQueryBuilderInterface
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

    public function executeById(mixed $id): void
    {
        $this->executor->execute($this->createQueryById($id));
    }

    #[NoDiscard]
    public function tryExecuteById(mixed $id): bool
    {
        return $this->executor->tryExecute($this->createQueryById($id));
    }

    #[NoDiscard]
    private function createQueryById(mixed $id): DeleteQueryBuilderInterface
    {
        $query = clone $this->queryBuilder;
        $query->addWhereGroup($this->model->createConditionBuilder($id));

        return $query;
    }

    #[NoDiscard]
    public function getSql(): string
    {
        return $this->executor->getSql($this->queryBuilder);
    }

    /** @return array<mixed> */
    #[NoDiscard]
    public function getParams(): array
    {
        return $this->executor->getParams($this->queryBuilder);
    }

    public function __clone(): void
    {
        $this->queryBuilder = clone $this->queryBuilder;
    }
}
