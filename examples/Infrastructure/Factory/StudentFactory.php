<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Factory;

use NoDiscard;
use WoohooLabs\Worm\Examples\Domain\Name;
use WoohooLabs\Worm\Examples\Domain\Student;
use WoohooLabs\Worm\Examples\Infrastructure\Model\StudentModel;
use WoohooLabs\Worm\Execution\IdentityMap;

use function array_map;

/**
 * @phpstan-type StudentRow array{
 *     id: int,
 *     first_name: string,
 *     last_name: string,
 *     introduction: string,
 *     birthday?: string|null,
 *     gender?: string|null,
 * }
 */
class StudentFactory extends AbstractFactory
{
    public function __construct(
        IdentityMap $identityMap,
        private StudentModel $model
    ) {
        parent::__construct($identityMap);
    }

    /**
     * @param array<StudentRow> $entities
     * @return Student[]
     */
    #[NoDiscard]
    public function createStudents(array $entities): array
    {
        return array_map(
            function (array $entity): Student {
                return $this->createStudent($entity);
            },
            $entities
        );
    }

    /** @param StudentRow $entity */
    #[NoDiscard]
    public function createStudent(array $entity): Student
    {
        $factory = function () use ($entity): Student {
            return new Student(
                $entity[$this->model->id],
                new Name(
                    $entity[$this->model->first_name],
                    $entity[$this->model->last_name]
                ),
                $entity[$this->model->introduction],
                $entity[$this->model->birthday] ?? null,
                $entity[$this->model->gender] ?? null
            );
        };

        return $this->createObject(Student::class, $this->model, $entity, $factory);
    }
}
