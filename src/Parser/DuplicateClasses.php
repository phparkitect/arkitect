<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/**
 * Names declared in more than one file. Several declarations in one file
 * are the branches of a condition, which their author meant.
 *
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
            $files = array_unique(\array_map(static fn (ParsedClass $class) => $class->filePath, $declarations));

            if (\count($files) > 1) {
                $duplicates[] = new DuplicateClass(...$declarations);
            }
        }

        return new self(...$duplicates);
    }

    /** Only the names that one of these classes declares. */
    public function involving(ParsedClass ...$classes): self
    {
        $names = [];
        foreach ($classes as $class) {
            $names[$class->fqcn] = true;
        }

        return new self(...array_filter(
            $this->items,
            static fn (DuplicateClass $duplicate) => isset($names[$duplicate->fqcn])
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
