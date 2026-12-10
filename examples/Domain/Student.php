<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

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

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): Name
    {
        return $this->name;
    }

    public function getBirthday(): ?string
    {
        return $this->birthday;
    }

    public function getGender(): ?string
    {
        return $this->gender;
    }

    public function getIntroduction(): string
    {
        return $this->introduction;
    }
}
