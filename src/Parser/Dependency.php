<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/**
 * One thing a class needs from elsewhere, and where in the file it was
 * written: the line is what lets a violation point at the dependency
 * itself instead of at the class declaration.
 */
abstract class Dependency
{
    public readonly string $name;

    public function __construct(
        string $name,
        public readonly int $line,
    ) {
        $this->name = (new Fqcn($name))->toString();

        if ($line < 1) {
            throw new \InvalidArgumentException(\sprintf("'%s' was given line %d: a dependency is written somewhere in a file, and every violation reports a line.", $name, $line));
        }
    }

    /** The name as the reader would write it, for messages and identities. */
    abstract public function toString(): string;
}
