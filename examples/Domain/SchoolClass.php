<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Domain;

use DateTimeImmutable;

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

    public function getId(): int
    {
        return $this->id;
    }

    public function getRoomId(): int
    {
        return $this->roomId;
    }

    public function getTeacherId(): int
    {
        return $this->teacherId;
    }

    /**
     * @return Student[]
     */
    public function getStudents(): array
    {
        return $this->students;
    }

    public function getDatetime(): DateTimeImmutable
    {
        return $this->datetime;
    }
}
