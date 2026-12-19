<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Query;

use PHPUnit\Framework\TestCase;
use WoohooLabs\Worm\Execution\QueryExecutor;
use WoohooLabs\Worm\Model\ModelInterface;
use WoohooLabs\Worm\Model\Relationship\HasManyRelationship;
use WoohooLabs\Worm\Query\SelectQueryBuilder;

final class TransitiveRelationshipsTest extends TestCase
{
    public function testSelfRelationshipIsIncludedOnce(): void
    {
        $model = self::createStub(ModelInterface::class);
        $model
            ->method("getTable")
            ->willReturn("nodes");
        $model
            ->method("getRelationshipNames")
            ->willReturn(["children"]);
        $model
            ->method("getRelationship")
            ->willReturn(new HasManyRelationship($model, $model, "parent_id", "id"));
        $this->assertRelationshipTree($model, ["children"]);
    }

    public function testEachSiblingCanFollowTheSamePathBackToItsParent(): void
    {
        $parent = self::createStub(ModelInterface::class);
        $parent
            ->method("getTable")
            ->willReturn("parents");
        $parent
            ->method("getRelationshipNames")
            ->willReturn(["first", "second"]);
        $child = self::createStub(ModelInterface::class);
        $child
            ->method("getTable")
            ->willReturn("children");
        $child
            ->method("getRelationshipNames")
            ->willReturn(["parent"]);
        $parent
            ->method("getRelationship")
            ->willReturn(new HasManyRelationship($parent, $child, "parent_id", "id"));
        $child
            ->method("getRelationship")
            ->willReturn(new HasManyRelationship($child, $parent, "id", "parent_id"));

        $this->assertRelationshipTree($parent, ["first" => ["parent"], "second" => ["parent"]]);
    }

    /** @param array<array-key, string|array<mixed>> $expected */
    private function assertRelationshipTree(ModelInterface $model, array $expected): void
    {
        $executor = $this->createMock(QueryExecutor::class);
        $executor
            ->expects(self::once())
            ->method("fetchAll")
            ->with($model, self::anything(), $expected)
            ->willReturn([]);
        $rows = (new SelectQueryBuilder($model, $executor))
            ->withAllTransitiveRelationships()
            ->fetchAll();
        self::assertSame([], $rows);
    }
}
