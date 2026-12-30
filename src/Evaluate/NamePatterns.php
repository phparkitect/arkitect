<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

final class NamePatterns
{
    /** @var list<NamePattern> */
    private readonly array $patterns;

    public function __construct(string ...$patterns)
    {
        $this->patterns = array_values(array_map(
            static fn (string $pattern) => new NamePattern($pattern),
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
}
