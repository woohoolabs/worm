<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Model;

use InvalidArgumentException;
use NoDiscard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use WoohooLabs\Worm\Tests\TestDouble\RecordModel;

use const INF;

final class PrimaryKeyTest extends TestCase
{
    public function testBooleanKeyUsesItsDatabaseIntegerRepresentation(): void
    {
        $model = new RecordModel("items");
        self::assertSame($model->getHashFromId(0), $model->getHashFromId(false));
        self::assertSame($model->getHashFromId("1"), $model->getHashFromId(true));
        self::assertNotSame($model->getHashFromId(""), $model->getHashFromId(false));
    }

    public function testDistinctFloatParametersDoNotShareACompositeIdentity(): void
    {
        $model = new RecordModel("items", ["x", "y"]);
        self::assertNotSame($model->getHash(["x" => 1.000000000000001, "y" => 0]), $model->getHash(["x" => 1.000000000000002, "y" => 0]));
        self::assertSame($model->getHash(["x" => 1.0, "y" => 0]), $model->getHash(["y" => "0", "x" => "1.0"]));
    }

    public function testPrimaryKeyColumnNamesCanHaveNonSequentialIndexes(): void
    {
        $single = new RecordModel("items", [4 => "id"]);
        self::assertSame(7, $single->getId(["id" => 7]));
        self::assertSame($single->getHashFromId(7), $single->getHashFromId(["id" => 7]));

        $id = ["tenant" => "x", "id" => 7];
        $model = new RecordModel("items", [4 => "tenant", 8 => "id"]);
        $expected = (new RecordModel("items", ["tenant", "id"]))
            ->createConditionBuilder($id)
            ->toConditions()
            ->getConditions();
        self::assertSame(
            $expected,
            $model
                ->createConditionBuilder($id)
                ->toConditions()
                ->getConditions()
        );
    }

    #[NoDiscard]
    public static function invalidKeys(): array
    {
        return [
            "missing" => [["left" => 1]],
            "null" => [["left" => 1, "right" => null]],
            "nested array" => [["left" => [], "right" => 1]],
            "object" => [["left" => new stdClass(), "right" => 1]],
            "non-finite float" => [["left" => INF, "right" => 1]],
        ];
    }

    /** @param array<mixed> $id */
    #[DataProvider("invalidKeys")]
    public function testInvalidCompositeKeysCannotIdentifyARow(array $id): void
    {
        $model = new RecordModel("items", ["left", "right"]);
        self::assertSame("", $model->getHashFromId($id));
        $this->expectException(InvalidArgumentException::class);
        $_ = $model->createConditionBuilder($id);
    }
}
