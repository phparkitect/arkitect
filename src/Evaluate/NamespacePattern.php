<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

use Arkitect\Parser\Fqcn;

/**
 * A namespace, which may carry wildcards. It contains the names declared in
 * it or beneath it, so the class `App\Domain` is not in the namespace
 * `App\Domain`.
 */
final class NamespacePattern
{
    private readonly WildcardPattern $pattern;

    public function __construct(string $value)
    {
        $this->pattern = new WildcardPattern($value);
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
