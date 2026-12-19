<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

use NoDiscard;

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

    #[NoDiscard]
    public function getId(): int
    {
        return $this->id;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    #[NoDiscard]
    public function getName(): string
    {
        return $this->name;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    #[NoDiscard]
    public function getDescription(): string
    {
        return $this->description;
    }

    #[NoDiscard]
    public function getCredit(): int
    {
        return $this->credit;
    }

    #[NoDiscard]
    public function getLanguage(): string
    {
        return $this->language;
    }

    /**
     * @return SchoolClass[]
     */
    #[NoDiscard]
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
