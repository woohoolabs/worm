<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Model;

use Override;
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

    #[Override]
    public function getTable(): string
    {
        return "students";
    }

    #[Override]
    public function getPrimaryKeys(): array
    {
        return [$this->id];
    }

    #[Override]
    protected function getRelationships(): array
    {
        return [];
    }
}
