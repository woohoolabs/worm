<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Model;

use WoohooLabs\Worm\Model\AbstractModel;

class StudentModel extends AbstractModel
{
    public string $id = "id";
    public string $first_name = "first_name";
    public string $last_name = "last_name";
    public string $birthday = "birthday";
    public string $gender = "gender";
    public string $introduction = "introduction";

    public function getTable(): string
    {
        return "students";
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
