<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Evaluate\NamespacePatterns;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class NotResideInOneOfTheseNamespaces implements Selector
{
    private readonly NamespacePatterns $patterns;

    /** @param list<string> $namespaces */
    public function __construct(array $namespaces)
    {
        $this->patterns = new NamespacePatterns(...$namespaces);
    }

    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return $this->patterns->contains($class->fqcn) ? Selection::No : Selection::Yes;
    }
}
