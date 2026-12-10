<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Factory;

use LogicException;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\ModelInterface;

abstract class AbstractFactory
{
    private IdentityMap $identityMap;

    public function __construct(IdentityMap $identityMap)
    {
        $this->identityMap = $identityMap;
    }

    /**
     * @param class-string<T> $class
     * @param array<string, mixed> $entity
     * @param callable(): T $factory
     * @return T
     *
     * @template T of object
     */
    protected function createObject(string $class, ModelInterface $model, array $entity, callable $factory): object
    {
        if ($model->getId($entity) === null) {
            throw new LogicException("The ID of the record must be present!");
        }

        $object = $this->identityMap->createObject($model, $entity, $factory);
        if (!$object instanceof $class) {
            throw new LogicException("Expected a managed instance of " . $class . ".");
        }

        return $object;
    }
}
