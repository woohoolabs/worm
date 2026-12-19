<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Model;

use PHPUnit\Framework\TestCase;
use WoohooLabs\Larva\Type\ColumnType;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;
use WoohooLabs\Worm\Tests\TestDouble\TypedRecordModel;

final class ColumnTypeTest extends TestCase
{
    public function testColumnsUseStrictComparisonUnlessTheModelOverridesThem(): void
    {
        $plain = new RecordModel("items");
        $typed = new TypedRecordModel("items", ["active" => ColumnType::Boolean, "touched" => ColumnType::NeverEquivalent]);

        self::assertSame(ColumnType::Strict, $plain->getColumnType("active"));
        self::assertSame(ColumnType::Strict, $typed->getColumnType("name"));
        self::assertSame(ColumnType::Boolean, $typed->getColumnType("active"));
        self::assertSame(ColumnType::NeverEquivalent, $typed->getColumnType("touched"));
    }
}
