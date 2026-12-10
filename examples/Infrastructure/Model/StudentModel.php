<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Model;

use WoohooLabs\Worm\Model\AbstractModel;

class StudentModel extends AbstractModel
{
    /** @var 'id' */
    public string $id = "id";
    /** @var 'first_name' */
    public string $first_name = "first_name";
    /** @var 'last_name' */
    public string $last_name = "last_name";
    /** @var 'birthday' */
    public string $birthday = "birthday";
    /** @var 'gender' */
    public string $gender = "gender";
    /** @var 'introduction' */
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
