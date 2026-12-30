<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

use Arkitect\Parser\Fqcn;

/**
 * A namespace, written with a separator at the end, which may carry
 * wildcards. It contains the names declared in it or beneath it, so the
 * class `App\Domain` is not in the namespace `App\Domain\`.
 */
final class NamespacePattern
{
    private readonly WildcardPattern $pattern;

    public function __construct(string $value)
    {
        $this->pattern = new WildcardPattern(rtrim($value, '\\'));

        // PHP lets a class and a namespace share a name: the separator is
        // the only thing in the string that says which one is meant
        if (!str_ends_with($value, '\\')) {
            throw new \InvalidArgumentException(\sprintf("'%s' does not end with a separator, so it could be a class: to name the namespace, write '%s\\\\'.", $value, $value));
        }
    }

    public function contains(string $name): bool
    {
        return $this->pattern->matchesStartOf((new Fqcn($name))->namespaceName());
    }

    public function toString(): string
    {
        return $this->pattern->toString();
    }
}
