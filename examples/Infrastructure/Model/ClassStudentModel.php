<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Model;

use NoDiscard;
use Override;
use WoohooLabs\Worm\Model\AbstractModel;

class ClassStudentModel extends AbstractModel
{
    public string $id = "id";
    public string $class_id = "class_id";
    public string $student_id = "student_id";

    #[NoDiscard]
    #[Override]
    public function getTable(): string
    {
        return "classes_students";
    }

    #[NoDiscard]
    #[Override]
    public function getPrimaryKeys(): array
    {
        return [$this->id];
    }

    #[NoDiscard]
    #[Override]
    protected function getRelationships(): array
    {
        return [];
    }
}
