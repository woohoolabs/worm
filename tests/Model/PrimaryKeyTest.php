<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Tests\Model;

use InvalidArgumentException;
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

    #[DataProvider("invalidKeys")]
    public function testInvalidCompositeKeysCannotIdentifyARow(array $id): void
    {
        $model = new RecordModel("items", ["left", "right"]);
        self::assertSame("", $model->getHashFromId($id));
        $this->expectException(InvalidArgumentException::class);
        $model->createConditionBuilder($id);
    }
}
