<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

final class NamespacePatterns
{
    /** @var list<NamespacePattern> */
    private readonly array $patterns;

    public function __construct(string ...$patterns)
    {
        $this->patterns = array_values(array_map(
            static fn (string $pattern) => new NamespacePattern($pattern),
            $patterns
        ));
    }

    /** Whether the name is the one written in any of the patterns. */
    public function matches(string $name): bool
    {
        foreach ($this->patterns as $pattern) {
            if ($pattern->matches($name)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the name is declared in any of the namespaces, or beneath it. */
    public function contains(string $name): bool
    {
        foreach ($this->patterns as $pattern) {
            if ($pattern->contains($name)) {
                return true;
            }
        }

        return false;
    }
}
