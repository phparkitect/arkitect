<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/**
 * @implements \IteratorAggregate<int, Dependency>
 */
final class Dependencies implements \IteratorAggregate, \Countable
{
    /** @var list<Dependency> */
    private array $items;

    public function __construct(Dependency ...$items)
    {
        $this->items = array_values($items);
    }

    public function resolveAmong(DeclaredFunctions $declared): self
    {
        return new self(...\array_map(
            static fn (Dependency $dependency) => $dependency instanceof FunctionDependency
                ? $dependency->resolveAmong($declared)
                : $dependency,
            $this->items
        ));
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return \count($this->items);
    }
}
