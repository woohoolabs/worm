<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

use NoDiscard;

class Student
{
    public function __construct(
        private int $id,
        private Name $name,
        private string $introduction,
        private ?string $birthday = null,
        private ?string $gender = null
    ) {
    }

    #[NoDiscard]
    public function getId(): int
    {
        return $this->id;
    }

    #[NoDiscard]
    public function getName(): Name
    {
        return $this->name;
    }

    #[NoDiscard]
    public function getBirthday(): ?string
    {
        return $this->birthday;
    }

    #[NoDiscard]
    public function getGender(): ?string
    {
        return $this->gender;
    }

    #[NoDiscard]
    public function getIntroduction(): string
    {
        return $this->introduction;
    }
}
