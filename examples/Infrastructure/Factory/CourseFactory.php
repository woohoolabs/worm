<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Factory;

use WoohooLabs\Worm\Examples\Domain\Course;
use WoohooLabs\Worm\Examples\Infrastructure\Model\CourseModel;
use WoohooLabs\Worm\Execution\IdentityMap;

use function array_map;

/**
 * @phpstan-import-type ClassRow from ClassFactory
 * @phpstan-type CourseRow array{
 *     id: int|numeric-string,
 *     name: string,
 *     description: string,
 *     credit: int|numeric-string,
 *     language: string,
 *     classes?: array<ClassRow>,
 * }
 */
class CourseFactory extends AbstractFactory
{
    private CourseModel $model;
    private ClassFactory $classFactory;

    public function __construct(IdentityMap $identityMap, CourseModel $model, ClassFactory $classFactory)
    {
        parent::__construct($identityMap);
        $this->model = $model;
        $this->classFactory = $classFactory;
    }

    /**
     * @param array<CourseRow> $entities
     * @return Course[]
     */
    public function createCourses(array $entities): array
    {
        return array_map(
            function (array $entity): Course {
                return $this->createCourse($entity);
            },
            $entities
        );
    }

    /** @param CourseRow $entity */
    public function createCourse(array $entity): Course
    {
        $factory = function () use ($entity): Course {
            return new Course(
                (int) $entity[$this->model->id],
                $entity[$this->model->name],
                $entity[$this->model->description],
                (int) $entity[$this->model->credit],
                $entity[$this->model->language],
                $this->classFactory->createClasses($entity[$this->model->classes] ?? [])
            );
        };

        return $this->createObject(Course::class, $this->model, $entity, $factory);
    }
}
