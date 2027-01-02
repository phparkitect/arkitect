<?php

declare(strict_types=1);

namespace Arkitect;

use Arkitect\Evaluate\DirectoryPattern;

/**
 * Each pattern is anchored at the root, so `vendor` is the project's own and
 * not a nested one — a monorepo package's, or composer-bin-plugin's.
 */
final class DirectoryPatterns
{
    /** @var list<DirectoryPattern> */
    private readonly array $patterns;

    public function __construct(string ...$patterns)
    {
        $this->patterns = array_values(\array_map(
            static fn (string $pattern) => new DirectoryPattern($pattern),
            $patterns
        ));
    }

    /** Whether the file at $path sits in any of the directories. */
    public function contains(string $path): bool
    {
        foreach ($this->patterns as $pattern) {
            if ($pattern->contains($path)) {
                return true;
            }
        }

        return false;
    }
}
