<?php

declare(strict_types=1);

namespace WoohooLabs\Worm;

use RuntimeException;

final class VersionConflict extends RuntimeException
{
    public function __construct(
        public readonly string $table,
        public readonly int $expectedVersion
    ) {
        parent::__construct("No record in $table matched the primary key and expected version $expectedVersion.");
    }
}
