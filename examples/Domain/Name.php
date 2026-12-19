<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

class Name
{
    public function __construct(
        private string $firstName,
        private string $lastName
    ) {
    }

    public function getName(): string
    {
        return $this->firstName . " " . $this->lastName;
    }
}
