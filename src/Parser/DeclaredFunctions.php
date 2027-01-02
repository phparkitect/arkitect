<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/** PHP looks functions up regardless of case, and so does this. */
final class DeclaredFunctions
{
    /** @var array<string, true> */
    private readonly array $names;

    public function __construct(string ...$names)
    {
        $this->names = array_fill_keys(\array_map(strtolower(...), $names), true);
    }

    public function contains(string $name): bool
    {
        return isset($this->names[strtolower($name)]);
    }
}
