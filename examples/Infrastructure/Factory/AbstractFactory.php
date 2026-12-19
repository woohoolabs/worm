<?php

declare(strict_types=1);

namespace WoohooLabs\Worm\Examples\Infrastructure\Factory;

use LogicException;
use NoDiscard;
use WoohooLabs\Worm\Execution\IdentityMap;
use WoohooLabs\Worm\Model\ModelInterface;

abstract class AbstractFactory
{
    public function __construct(
        private IdentityMap $identityMap
    ) {
    }

    /**
     * @param class-string<T> $class
     * @param array<string, mixed> $entity
     * @param callable(): T $factory
     * @return T
     *
     * @template T of object
     */
    #[NoDiscard]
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
