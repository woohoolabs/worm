<?php

declare(strict_types=1);

namespace WoohooLabs\Worm;

use RuntimeException;

final class RecordNotUpdated extends RuntimeException
{
    public function __construct(
        public readonly string $table
    ) {
        parent::__construct("The previously loaded record in $table could not be updated.");
    }
}
