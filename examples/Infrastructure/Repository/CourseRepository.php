<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Repository;

use NoDiscard;
use WoohooLabs\Worm\Examples\Domain\Course;
use WoohooLabs\Worm\Examples\Infrastructure\Factory\CourseFactory;
use WoohooLabs\Worm\Examples\Infrastructure\Model\CourseModel;
use WoohooLabs\Worm\Query\ConditionBuilder;
use WoohooLabs\Worm\Worm;

/** @phpstan-import-type CourseRow from CourseFactory */
class CourseRepository extends AbstractRepository
{
    private CourseFactory $courseFactory;

    public function __construct(
        Worm $worm,
        private CourseModel $model,
        CourseFactory $factory
    ) {
        parent::__construct($worm);
        $this->courseFactory = $factory;
    }

    /**
     * @return Course[]
     */
    #[NoDiscard]
    public function getCoursesInRoom(int $roomNumber): array
    {
        /** @var array<CourseRow> $courses */
        $courses = $this->worm
            ->query($this->model)
            ->withAllTransitiveRelationships()
            ->where(
                ConditionBuilder::create($this->model)
                    ->has(
                        $this->model->classes,
                        ConditionBuilder::create()
                            ->columnToValue($this->model->classModel->room_id, "=", $roomNumber)
                    )
            )
            ->fetchAll();

        return $this->courseFactory->createCourses($courses);
    }

    public function save(Course $course): void
    {
        $record = $this->model->mapCourse($course);

        $classRecords = [];
        foreach ($course->getClasses() as $class) {
            $classRecords[] = $this->model->getClassModel()->mapClass($course, $class);
        }

        $this->worm->beginTransaction();

        $this->worm->save($this->model, $record, $course);
        $this->worm->saveRelatedEntities(
            $this->model,
            $this->model->classes,
            $record,
            $classRecords,
            $course->getClasses()
        );

        $this->worm->rollback();
    }
}
