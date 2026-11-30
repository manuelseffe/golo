<?php

declare(strict_types=1);

namespace Golo;

use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

class Container
{
    protected array $bindings = [];

    public function set(string $abstract, mixed $concrete): void
    {
        $this->bindings[$abstract] = $concrete;
    }

    public function has(string $abstract): bool
    {
        return array_key_exists($abstract, $this->bindings);
    }

    public function get(string $abstract): mixed
    {
        if (array_key_exists($abstract, $this->bindings)) {
            $concrete = $this->bindings[$abstract];

            if (is_callable($concrete)) {
                return $concrete($this);
            }

            if (is_string($concrete) && class_exists($concrete)) {
                return $this->resolve($concrete);
            }

            return $concrete;
        }

        if (class_exists($abstract)) {
            return $this->resolve($abstract);
        }

        throw new \Exception("Service not found: {$abstract}");
    }

    protected function resolve(string $class): object
    {
        $reflection = new ReflectionClass($class);

        if (!$constructor = $reflection->getConstructor()) {
            return new $class();
        }

        $dependencies = array_map(
            function (ReflectionParameter $param) {
                $type = $param->getType();

                if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                    if ($param->isDefaultValueAvailable()) {
                        return $param->getDefaultValue();
                    }

                    throw new \Exception(
                        "Unable to resolve dependency: {$param->getName()}"
                    );
                }

                return $this->get($type->getName());
            },
            $constructor->getParameters()
        );

        return $reflection->newInstanceArgs($dependencies);
    }
}
