<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Repository;

use WoohooLabs\Worm\Worm;

abstract class AbstractRepository
{
    public function __construct(
        protected Worm $worm
    ) {
    }
}
