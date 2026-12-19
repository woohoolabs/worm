<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Model;

use NoDiscard;
use Override;
use WoohooLabs\Worm\Examples\Domain\Course;
use WoohooLabs\Worm\Examples\Domain\SchoolClass;
use WoohooLabs\Worm\Model\AbstractModel;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;

class ClassModel extends AbstractModel
{
    /** @var 'id' */
    public string $id = "id";
    public string $course_id = "course_id";
    /** @var 'room_id' */
    public string $room_id = "room_id";
    /** @var 'teacher_id' */
    public string $teacher_id = "teacher_id";
    /** @var 'students' */
    public string $students = "students";
    /** @var 'datetime' */
    public string $datetime = "datetime";

    public function __construct(
        private ClassStudentModel $classStudentModel,
        private StudentModel $studentModel
    ) {
        parent::__construct();
    }

    #[NoDiscard]
    #[Override]
    public function getTable(): string
    {
        return "classes";
    }

    #[NoDiscard]
    #[Override]
    public function getPrimaryKeys(): array
    {
        return [$this->id];
    }

    /** @return array<string, int|string> */
    #[NoDiscard]
    public function mapClass(Course $course, SchoolClass $class): array
    {
        return [
            $this->id => $class->getId(),
            $this->course_id => $course->getId(),
            $this->room_id => $class->getRoomId(),
            $this->teacher_id => $class->getTeacherId(),
            $this->datetime => $class->getDatetime()->format("Y-m-d H:i:s"),
        ];
    }

    #[NoDiscard]
    #[Override]
    protected function getRelationships(): array
    {
        return [
            "students" => function (): RelationshipInterface {
                return $this
                    ->hasManyThrough(
                        $this->id,
                        $this->classStudentModel,
                        $this->classStudentModel->class_id,
                        $this->classStudentModel->student_id,
                        $this->studentModel,
                        $this->studentModel->id
                    )
                    ->toRelationship();
            },
        ];
    }
}
