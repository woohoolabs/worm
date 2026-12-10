<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Model;

use PHPUnit\Framework\TestCase;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\Relationship\HasManyRelationship;
use WoohooLabs\Worm\Model\Relationship\HasOneRelationship;
use WoohooLabs\Worm\Tests\TestDouble\DummyModel;

final class RelationshipMatchingTest extends TestCase
{
    public function testRelationshipMatchingSkipsMissingAndNullKeysOnBothSides(): void
    {
        $parent = new DummyModel();
        $item = new DummyModel();
        $parents = [[], ["id" => null], ["id" => ""], ["id" => 0]];
        $match = ["id" => 1, "parent_id" => 0];
        $items = [["id" => 2], ["id" => 3, "parent_id" => null], $match];

        $one = new HasOneRelationship($parent, $item, "parent_id", "id");
        self::assertSame(
            [[], ["id" => null], ["id" => ""], ["id" => 0, "item" => $match]],
            $one->matchRelationship($parents, "item", $items, new IdentityMap())
        );

        $many = new HasManyRelationship($parent, $item, "parent_id", "id");
        self::assertSame(
            [[], ["id" => null], ["id" => ""], ["id" => 0, "items" => [$match]]],
            $many->matchRelationship($parents, "items", $items, new IdentityMap())
        );
    }
}
