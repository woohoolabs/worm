<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Model;

use NoDiscard;

use function is_bool;
use function is_finite;
use function is_float;
use function is_scalar;
use function json_encode;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;

/** @internal */
final class KeyValue
{
    #[NoDiscard]
    public static function normalize(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? "1" : "0";
        }
        if (is_float($value)) {
            return is_finite($value) ? json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) : null;
        }

        return is_scalar($value) ? (string) $value : null;
    }
}
