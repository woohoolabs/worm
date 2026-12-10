<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Model;

use WoohooLabs\Worm\Examples\Domain\Course;
use WoohooLabs\Worm\Model\AbstractModel;
use WoohooLabs\Worm\Model\Relationship\RelationshipInterface;

class CourseModel extends AbstractModel
{
    /** @var 'id' */
    public string $id = "id";
    /** @var 'name' */
    public string $name = "name";
    /** @var 'description' */
    public string $description = "description";
    /** @var 'credit' */
    public string $credit = "credit";
    /** @var 'language' */
    public string $language = "language";
    /** @var 'classes' */
    public string $classes = "classes";
    public ClassModel $classModel;

    public function __construct(ClassModel $classModel)
    {
        $this->classModel = $classModel;
        parent::__construct();
    }

    public function getTable(): string
    {
        return "courses";
    }

    public function getPrimaryKeys(): array
    {
        return [$this->id];
    }

    public function getClassModel(): ClassModel
    {
        return $this->classModel;
    }

    /** @return array<string, int|string> */
    public function mapCourse(Course $course): array
    {
        return [
            $this->id => $course->getId(),
            $this->name => $course->getName(),
            $this->description => $course->getDescription(),
            $this->credit => $course->getCredit(),
        ];
    }

    protected function getRelationships(): array
    {
        return [
            $this->classes => function (): RelationshipInterface {
                return $this
                    ->hasMany($this->classModel, $this->classModel->course_id, $this->id, true)
                    ->toRelationship();
            },
        ];
    }
}
