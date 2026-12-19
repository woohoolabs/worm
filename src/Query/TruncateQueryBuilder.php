<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Query;

use NoDiscard;
use WoohooLabs\Larva\Query\Truncate\TruncateQueryBuilder as LarvaTruncateQueryBuilder;
use WoohooLabs\Larva\Query\Truncate\TruncateQueryBuilderInterface;
use WoohooLabs\Worm\Execution\QueryExecutor;
use WoohooLabs\Worm\Model\ModelInterface;

class TruncateQueryBuilder
{
    private LarvaTruncateQueryBuilder $queryBuilder;

    public function __construct(
        ModelInterface $model,
        private readonly QueryExecutor $executor
    ) {
        $this->queryBuilder = new LarvaTruncateQueryBuilder();
        $this->queryBuilder->table($model->getTable());
    }

    #[NoDiscard]
    public function getQueryBuilder(): TruncateQueryBuilderInterface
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
