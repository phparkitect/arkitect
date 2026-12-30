<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/** @implements \IteratorAggregate<int, TypeReference> */
final class TypeReferences implements \IteratorAggregate, \Countable
{
    /** @var list<TypeReference> */
    private array $items;

    public function __construct(TypeReference ...$items)
    {
        $this->items = array_values($items);
    }

    public function contains(string $name): bool
    {
        foreach ($this->items as $reference) {
            if ($reference->name === $name) {
                return true;
            }
        }

        return false;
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
