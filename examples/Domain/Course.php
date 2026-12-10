<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

class Course
{
    /**
     * @param SchoolClass[] $classes
     */
    public function __construct(
        private int $id,
        private string $name,
        private string $description,
        private int $credit,
        private string $language,
        private array $classes
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getCredit(): int
    {
        return $this->credit;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    /**
     * @return SchoolClass[]
     */
    public function getClasses(): array
    {
        return $this->classes;
    }

    public function removeClass(int $id): void
    {
        foreach ($this->classes as $key => $class) {
            if ($class->getId() === $id) {
                unset($this->classes[$key]);

                return;
            }
        }
    }
}
