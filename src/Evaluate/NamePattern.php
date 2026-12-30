<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

/** The name of a class or function, which may carry wildcards. */
final class NamePattern
{
    private readonly WildcardPattern $pattern;

    public function __construct(string $value)
    {
        $this->pattern = new WildcardPattern($value);

        if (str_ends_with($value, '\\')) {
            throw new \InvalidArgumentException(\sprintf("'%s' ends with a separator, so it is a namespace: a class or function is expected here, written without it.", $value));
        }
    }

    public function matches(string $name): bool
    {
        return $this->pattern->matches($name);
    }

    public function toString(): string
    {
        return $this->pattern->toString();
    }
}
