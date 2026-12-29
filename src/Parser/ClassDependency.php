<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/** Interfaces, traits and enums included. */
final class ClassDependency extends Dependency
{
    public function toString(): string
    {
        return $this->name;
    }
}
