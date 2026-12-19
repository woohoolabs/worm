<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Query;

use NoDiscard;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilder as LarvaSelectQueryBuilder;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Worm\Execution\QueryExecutor;
use WoohooLabs\Worm\Model\ModelInterface;

class SelectQueryBuilder
{
    private LarvaSelectQueryBuilder $queryBuilder;
    private bool $trackChanges = true;
    /** @var array<array-key, string|array<mixed>> */
    private array $relationships = [];

    public function __construct(
        private readonly ModelInterface $model,
        private readonly QueryExecutor $executor
    ) {
        $this->queryBuilder = new LarvaSelectQueryBuilder();
        $this->queryBuilder->from($model->getTable());
    }

    /** @param array<string> $columns */
    public function selectColumns(array $columns): SelectQueryBuilder
    {
        $this->queryBuilder->selectColumns($columns);

        return $this;
    }

    public function selectColumn(string $column): SelectQueryBuilder
    {
        $this->queryBuilder->selectColumn($column);

        return $this;
    }

    /** @param array<string> $expressions */
    public function selectExpressions(array $expressions): SelectQueryBuilder
    {
        $this->queryBuilder->selectExpressions($expressions);

        return $this;
    }

    public function selectExpression(string $expression, string $alias = ""): SelectQueryBuilder
    {
        $this->queryBuilder->selectExpression($expression, $alias);

        return $this;
    }

    public function distinct(bool $isDistinct = true): SelectQueryBuilder
    {
        $this->queryBuilder->distinct($isDistinct);

        return $this;
    }

    public function withoutChangeTracking(): SelectQueryBuilder
    {
        $this->trackChanges = false;

        return $this;
    }

    public function withAllRelationships(): SelectQueryBuilder
    {
        $this->relationships = $this->model->getRelationshipNames();

        return $this;
    }

    public function withAllTransitiveRelationships(): SelectQueryBuilder
    {
        $this->relationships = $this->getModelRelationships($this->model);

        return $this;
    }

    /** @param array<array-key, string|array<mixed>> $relationships */
    public function withRelationships(array $relationships): SelectQueryBuilder
    {
        $this->relationships = $relationships;

        return $this;
    }

    public function where(ConditionBuilder $where): SelectQueryBuilder
    {
        $this->queryBuilder->where($where->getConditionBuilder());

        return $this;
    }

    public function addWhereGroup(ConditionBuilder $where): SelectQueryBuilder
    {
        $this->queryBuilder->addWhereGroup($where->getConditionBuilder());

        return $this;
    }

    public function groupBy(string $attribute): SelectQueryBuilder
    {
        $this->queryBuilder->groupBy($attribute);

        return $this;
    }

    /** @param array<string> $attributes */
    public function groupByAttribute(array $attributes): SelectQueryBuilder
    {
        $this->queryBuilder->groupByAttributes($attributes);

        return $this;
    }

    public function having(ConditionBuilder $having): SelectQueryBuilder
    {
        $this->queryBuilder->having($having->getConditionBuilder());

        return $this;
    }

    public function addHavingGroup(ConditionBuilder $having): SelectQueryBuilder
    {
        $this->queryBuilder->addHavingGroup($having->getConditionBuilder());

        return $this;
    }

    public function orderBy(string $attribute, string $direction = "ASC"): SelectQueryBuilder
    {
        $this->queryBuilder->orderByAttribute($attribute, $direction);

        return $this;
    }

    public function limit(?int $limit): SelectQueryBuilder
    {
        $this->queryBuilder->limit($limit);

        return $this;
    }

    public function offset(?int $offset): SelectQueryBuilder
    {
        $this->queryBuilder->offset($offset);

        return $this;
    }

    public function lockForShare(): SelectQueryBuilder
    {
        $this->queryBuilder->lockForShare();

        return $this;
    }

    public function lockForUpdate(): SelectQueryBuilder
    {
        $this->queryBuilder->lockForUpdate();

        return $this;
    }

    #[NoDiscard]
    public function getQueryBuilder(): SelectQueryBuilderInterface
    {
        return $this->queryBuilder;
    }

    /** @return array<string, mixed> */
    #[NoDiscard]
    public function fetchById(mixed $id): array
    {
        $query = clone $this->queryBuilder;
        $query
            ->addWhereGroup($this->model->createConditionBuilder($id))
            ->limit(1);

        return $this->executor->fetchOne($this->model, $query, $this->relationships, $this->trackChanges);
    }

    /** @return array<string, mixed> */
    #[NoDiscard]
    public function fetchFirst(): array
    {
        $query = clone $this->queryBuilder;
        $query->limit(1);

        return $this->executor->fetchOne($this->model, $query, $this->relationships, $this->trackChanges);
    }

    /** @return array<array<string, mixed>> */
    #[NoDiscard]
    public function fetchAll(): array
    {
        return $this->executor->fetchAll($this->model, $this->queryBuilder, $this->relationships, $this->trackChanges);
    }

    #[NoDiscard]
    public function fetchColumn(): mixed
    {
        return $this->executor->fetchColumn($this->queryBuilder);
    }

    #[NoDiscard]
    public function fetchCount(string $column = "*"): int
    {
        $count = LarvaSelectQueryBuilder::create()
            ->selectCount($column)
            ->fromSubquery($this->queryBuilder, "worm_count");

        return (int) $this->executor->fetchColumn($count);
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

    /**
     * @param array<class-string, array<string, true>> $ancestors
     * @return array<array-key, string|array<mixed>>
     */
    #[NoDiscard]
    private function getModelRelationships(ModelInterface $model, array $ancestors = []): array
    {
        $result = [];
        $ancestors[$model::class][$model->getTable()] = true;

        foreach ($model->getRelationshipNames() as $relationshipName) {
            $related = $model
                ->getRelationship($relationshipName)
                ->getModel();
            if (isset($ancestors[$related::class][$related->getTable()]) || $related->getRelationshipNames() === []) {
                $result[] = $relationshipName;
            } else {
                $result[$relationshipName] = $this->getModelRelationships($related, $ancestors);
            }
        }

        return $result;
    }

    public function __clone(): void
    {
        $this->queryBuilder = clone $this->queryBuilder;
    }
}
