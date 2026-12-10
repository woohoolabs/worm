<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Model;

use WoohooLabs\Worm\Model\AbstractModel;

class ClassStudentModel extends AbstractModel
{
    public string $id = "id";
    public string $class_id = "class_id";
    public string $student_id = "student_id";

    public function getTable(): string
    {
        return "classes_students";
    }

    public function getPrimaryKeys(): array
    {
        return [$this->id];
    }

    protected function getRelationships(): array
    {
        return [];
    }
}
