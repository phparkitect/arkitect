<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Evaluate\NamespacePattern;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/**
 * Everything outside a list of namespaces. Selectors combine with and, so
 * leaving out several namespaces previously required one NotResideInNamespace
 * selector per namespace.
 */
final class NotResideInOneOfTheseNamespaces implements Selector
{
    /** @var list<NamespacePattern> */
    private readonly array $patterns;

    /** @param list<string> $namespaces */
    public function __construct(array $namespaces)
    {
        $this->patterns = array_map(static fn (string $n) => new NamespacePattern($n), $namespaces);
    }

    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        foreach ($this->patterns as $pattern) {
            if ($pattern->contains($class->fqcn)) {
                return Selection::No;
            }
        }

        return Selection::Yes;
    }
}
