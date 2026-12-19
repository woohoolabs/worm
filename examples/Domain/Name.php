<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

use NoDiscard;

class Name
{
    public function __construct(
        private string $firstName,
        private string $lastName
    ) {
    }

    #[NoDiscard]
    public function getName(): string
    {
        return $this->firstName . " " . $this->lastName;
    }
}
