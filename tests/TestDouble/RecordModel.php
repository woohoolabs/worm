<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\TestDouble;

use NoDiscard;
use Override;
use WoohooLabs\Larva\Query\Condition\ConditionBuilder;
use WoohooLabs\Worm\Model\AbstractModel;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;

class RecordModel extends AbstractModel
{
    /** @param array<string> $keys */
    public function __construct(
        private readonly string $table,
        private readonly array $keys = ["id"]
    ) {
        parent::__construct();
    }

    #[NoDiscard]
    #[Override]
    public function getTable(): string
    {
        return $this->table;
    }

    #[NoDiscard]
    #[Override]
    public function getPrimaryKeys(): array
    {
        return $this->keys;
    }

    #[NoDiscard]
    #[Override]
    protected function getRelationships(): array
    {
        if ($this->table !== "parents") {
            return [];
        }

        return [
            "items" => fn (): RelationshipInterface => $this
                ->hasMany(new self("items"), "parent_id", "id", true)
                ->toRelationship(),
            "members" => fn (): RelationshipInterface => $this
                ->hasMany(new self("members", ["parent_id", "id"]), "parent_id", "id")
                ->toRelationship(),
            "notes" => fn (): RelationshipInterface => $this
                ->hasMany(new self("notes"), "parent_id", "id")
                ->toRelationship(),
            "filtered" => fn (): RelationshipInterface => $this
                ->hasMany(new self("items"), "parent_id", "id")
                ->where(
                    ConditionBuilder::create()
                        ->columnToValue("id", ">", 0)
                )
                ->toRelationship(),
            "first" => fn (): RelationshipInterface => $this
                ->hasMany(new self("items"), "parent_id", "id")
                ->orderBy("id")
                ->limit(1)
                ->toRelationship(),
            "reference" => fn (): RelationshipInterface => $this
                ->belongsToOne(new self("items"), "item_id", "id")
                ->toRelationship(),
            "linked" => fn (): RelationshipInterface => $this
                ->hasManyThrough("id", new self("links"), "owner", "item", new self("items"), "id", true)
                ->toRelationship(),
        ];
    }
}
