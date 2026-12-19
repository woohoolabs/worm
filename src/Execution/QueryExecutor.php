<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Execution;

use NoDiscard;
use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Query\Delete\DeleteQueryBuilderInterface;
use WoohooLabs\Larva\Query\DmlCommandBuilderInterface;
use WoohooLabs\Larva\Query\Insert\InsertQueryBuilderInterface;
use WoohooLabs\Larva\Query\QueryBuilderInterface;
use WoohooLabs\Larva\Query\Select\SelectQueryBuilderInterface;
use WoohooLabs\Larva\Query\Truncate\TruncateQueryBuilderInterface;
use WoohooLabs\Larva\Query\Update\UpdateQueryBuilderInterface;
use WoohooLabs\Worm\Model\ModelInterface;

use function in_array;
use function is_array;

class QueryExecutor
{
    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly IdentityMap $identityMap
    ) {
    }

    /**
     * @param array<array-key, string|array<mixed>> $relationships
     * @return array<string, mixed>
     */
    #[NoDiscard]
    public function fetchOne(
        ModelInterface $model,
        SelectQueryBuilderInterface $queryBuilder,
        array $relationships,
        bool $trackChanges = true
    ): array {
        $entities = $this->createEntities($model, $queryBuilder, $relationships, $trackChanges);

        return $entities[0] ?? [];
    }

    /**
     * @param array<array-key, string|array<mixed>> $relationships
     * @return array<array<string, mixed>>
     */
    #[NoDiscard]
    public function fetchAll(
        ModelInterface $model,
        SelectQueryBuilderInterface $queryBuilder,
        array $relationships,
        bool $trackChanges = true
    ): array {
        return $this->createEntities($model, $queryBuilder, $relationships, $trackChanges);
    }

    #[NoDiscard]
    public function fetchColumn(SelectQueryBuilderInterface $queryBuilder): mixed
    {
        return $queryBuilder->fetchColumn($this->connection);
    }

    public function execute(DmlCommandBuilderInterface $queryBuilder): void
    {
        $queryBuilder->execute($this->connection);
        $this->invalidate($queryBuilder);
    }

    #[NoDiscard]
    public function tryExecute(DmlCommandBuilderInterface $queryBuilder): bool
    {
        if ($queryBuilder->tryExecute($this->connection) === false) {
            return false;
        }

        $this->invalidate($queryBuilder);

        return true;
    }

    #[NoDiscard]
    public function executeStatement(InsertQueryBuilderInterface|UpdateQueryBuilderInterface|DeleteQueryBuilderInterface $queryBuilder): int
    {
        $count = $queryBuilder->executeStatement($this->connection);
        $this->invalidate($queryBuilder);

        return $count;
    }

    private function invalidate(DmlCommandBuilderInterface $queryBuilder): void
    {
        $this->identityMap->invalidate(
            match (true) {
                $queryBuilder instanceof InsertQueryBuilderInterface => $queryBuilder->toQuery()->getInto(),
                $queryBuilder instanceof UpdateQueryBuilderInterface => $queryBuilder->toQuery()->getTable()["table"] ?? null,
                $queryBuilder instanceof DeleteQueryBuilderInterface => $queryBuilder->toQuery()->getFrom(),
                $queryBuilder instanceof TruncateQueryBuilderInterface => $queryBuilder->toQuery()->getTable(),
                default => null,
            }
        );
    }

    #[NoDiscard]
    public function getSql(QueryBuilderInterface $queryBuilder): string
    {
        return $queryBuilder->getSql($this->connection);
    }

    /** @return array<mixed> */
    #[NoDiscard]
    public function getParams(QueryBuilderInterface $queryBuilder): array
    {
        return $queryBuilder->getParams($this->connection);
    }

    #[NoDiscard]
    public function getIdentityMap(): IdentityMap
    {
        return $this->identityMap;
    }

    /**
     * @param array<array-key, string|array<mixed>> $relationships
     * @return array<array<string, mixed>>
     */
    #[NoDiscard]
    private function createEntities(
        ModelInterface $model,
        SelectQueryBuilderInterface $selectQueryBuilder,
        array $relationships,
        bool $trackChanges
    ): array {
        $entities = $selectQueryBuilder->fetchAll($this->connection);
        $this->registerRows($model, $selectQueryBuilder, $entities, $trackChanges);

        return $this->matchRelationships(
            $model,
            $entities,
            $relationships,
            $trackChanges
        );
    }

    /**
     * @param array<array<string, mixed>> $entities
     * @param array<array-key, string|array<mixed>> $relationships
     * @return array<array<string, mixed>>
     */
    #[NoDiscard]
    private function matchRelationships(
        ModelInterface $model,
        array $entities,
        array $relationships,
        bool $trackChanges
    ): array {
        if ($entities === []) {
            return $entities;
        }

        $knownNames = $model->getRelationshipNames();
        foreach ($relationships as $key => $selection) {
            $relationshipName = is_array($selection) ? $key : $selection;
            if (!in_array($relationshipName, $knownNames, true)) {
                continue;
            }

            $relationshipModel = $model->getRelationship($relationshipName);

            $relationshipQuery = $relationshipModel->getQueryBuilder($entities);
            $relatedEntities = $relationshipQuery->fetchAll($this->connection);
            $relatedModel = $relationshipModel->getModel();
            $this->registerRows($relatedModel, $relationshipQuery, $relatedEntities, $trackChanges, related: true);

            if (is_array($selection)) {
                $relatedEntities = $this->matchRelationships(
                    $relationshipModel->getModel(),
                    $relatedEntities,
                    $selection,
                    $trackChanges
                );
            }

            $entities = $relationshipModel->matchRelationship(
                $entities,
                $relationshipName,
                $relatedEntities,
                $this->identityMap
            );
        }

        return $entities;
    }

    /** @param array<array<string, mixed>> $rows */
    private function registerRows(
        ModelInterface $model,
        SelectQueryBuilderInterface $builder,
        array $rows,
        bool $trackChanges,
        bool $related = false
    ): void {
        if ($rows === []) {
            return;
        }

        $table = $model->getTable();
        $plain = $this->isPlainSelection($model, $builder);
        $remember = $this->identityMap->tracksChanges() && ($plain || $trackChanges === false);
        foreach ($rows as $row) {
            $hash = $model->getHash($row);
            if ($hash === "") {
                continue;
            }

            if ($remember) {
                $this->identityMap->rememberRecord($table, $hash, $row, $trackChanges);
            }

            // An expression or join can shadow the primary key. Only a plain read confirms an invalidated row.
            if ($plain === false && $this->identityMap->getState($table, $hash) === IdentityMap::STATE_UNKNOWN) {
                continue;
            }
            if ($related) {
                // Relationship matching registers new identities after applying per-parent limits.
                if ($this->identityMap->getState($table, $hash) === IdentityMap::STATE_UNKNOWN) {
                    $this->identityMap->addIdentity($table, $hash);
                }
                continue;
            }

            $this->identityMap->observeRecord($table, $hash, $row);
            $this->identityMap->addIdentity($table, $hash);
        }
    }

    #[NoDiscard]
    private function isPlainSelection(ModelInterface $model, SelectQueryBuilderInterface $builder): bool
    {
        $query = $builder->toQuery();
        $from = $query->getFrom();
        if (
            ($from["type"] ?? null) !== "table" || $from["table"] !== $model->getTable()
            || $query->getJoins() !== [] || $query->getUnions() !== []
        ) {
            return false;
        }
        // Computed values or aliases may shadow an actual column, including the primary key.
        foreach ($query->getSelectExpressions() as $selection) {
            if ($selection["type"] !== "column" || $selection["alias"] !== "") {
                return false;
            }
        }

        return true;
    }
}
