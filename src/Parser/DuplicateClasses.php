<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/**
 * @implements \IteratorAggregate<int, DuplicateClass>
 */
final class DuplicateClasses implements \IteratorAggregate, \Countable
{
    /** @var list<DuplicateClass> */
    private array $items;

    public function __construct(DuplicateClass ...$items)
    {
        $this->items = array_values($items);
    }

    public static function among(ParsedClass ...$classes): self
    {
        $byFqcn = [];
        foreach ($classes as $class) {
            $byFqcn[$class->fqcn][] = $class;
        }

        $duplicates = [];
        foreach ($byFqcn as $declarations) {
            if (\count($declarations) > 1) {
                $duplicates[] = new DuplicateClass(...$declarations);
            }
        }

        return new self(...$duplicates);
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
