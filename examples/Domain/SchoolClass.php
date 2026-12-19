<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

use DateTimeImmutable;
use NoDiscard;

class SchoolClass
{
    private DateTimeImmutable $datetime;

    /**
     * @param Student[] $students
     */
    public function __construct(
        private int $id,
        private int $roomId,
        private int $teacherId,
        private array $students,
        DateTimeImmutable $time
    ) {
        $this->datetime = $time;
    }

    #[NoDiscard]
    public function getId(): int
    {
        return $this->id;
    }

    #[NoDiscard]
    public function getRoomId(): int
    {
        return $this->roomId;
    }

    #[NoDiscard]
    public function getTeacherId(): int
    {
        return $this->teacherId;
    }

    /**
     * @return Student[]
     */
    #[NoDiscard]
    public function getStudents(): array
    {
        return $this->students;
    }

    #[NoDiscard]
    public function getDatetime(): DateTimeImmutable
    {
        return $this->datetime;
    }
}
