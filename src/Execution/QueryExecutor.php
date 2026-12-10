<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Execution;

use WoohooLabs\Larva\Connection\ConnectionInterface;
use WoohooLabs\Larva\Query\Delete\DeleteQueryBuilderInterface;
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
    public function fetchOne(
        ModelInterface $model,
        SelectQueryBuilderInterface $queryBuilder,
        array $relationships
    ): array {
        $entities = $this->createEntities($model, $queryBuilder, $relationships);

        return $entities[0] ?? [];
    }

    /**
     * @param array<array-key, string|array<mixed>> $relationships
     * @return array<array<string, mixed>>
     */
    public function fetchAll(
        ModelInterface $model,
        SelectQueryBuilderInterface $queryBuilder,
        array $relationships
    ): array {
        return $this->createEntities($model, $queryBuilder, $relationships);
    }

    public function fetchColumn(SelectQueryBuilderInterface $queryBuilder): mixed
    {
        return $queryBuilder->fetchColumn($this->connection);
    }

    public function insert(InsertQueryBuilderInterface $queryBuilder): bool
    {
        return $queryBuilder->execute($this->connection);
    }

    public function update(UpdateQueryBuilderInterface $queryBuilder): bool
    {
        return $queryBuilder->execute($this->connection);
    }

    public function delete(DeleteQueryBuilderInterface $queryBuilder): bool
    {
        return $queryBuilder->execute($this->connection);
    }

    public function truncate(TruncateQueryBuilderInterface $queryBuilder): bool
    {
        return $queryBuilder->execute($this->connection);
    }

    public function getSql(QueryBuilderInterface $queryBuilder): string
    {
        return $queryBuilder->getSql($this->connection);
    }

    /** @return array<mixed> */
    public function getParams(QueryBuilderInterface $queryBuilder): array
    {
        return $queryBuilder->getParams($this->connection);
    }

    public function getIdentityMap(): IdentityMap
    {
        return $this->identityMap;
    }

    /**
     * @param array<array-key, string|array<mixed>> $relationships
     * @return array<array<string, mixed>>
     */
    private function createEntities(
        ModelInterface $model,
        SelectQueryBuilderInterface $selectQueryBuilder,
        array $relationships
    ): array {
        $entities = $selectQueryBuilder->fetchAll($this->connection);

        foreach ($entities as $entity) {
            $hash = $model->getHash($entity);

            if ($hash !== "") {
                $this->identityMap->observeRecord($model->getTable(), $hash, $entity);
                $this->identityMap->addIdentity($model->getTable(), $hash);
            }
        }

        return $this->matchRelationships(
            $model,
            $entities,
            $relationships
        );
    }

    /**
     * @param array<array<string, mixed>> $entities
     * @param array<array-key, string|array<mixed>> $relationships
     * @return array<array<string, mixed>>
     */
    private function matchRelationships(
        ModelInterface $model,
        array $entities,
        array $relationships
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

            if (is_array($selection)) {
                $relatedEntities = $this->matchRelationships(
                    $relationshipModel->getModel(),
                    $relatedEntities,
                    $selection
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
}
