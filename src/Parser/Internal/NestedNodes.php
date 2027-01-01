<?php

declare(strict_types=1);

namespace Arkitect\Parser\Internal;

use PhpParser\Node;

/**
 * The given nodes and everything below them, in source order.
 *
 * @internal
 */
final class NestedNodes
{
    /** @var list<Node> */
    private array $nodes = [];

    public function __construct(Node ...$roots)
    {
        foreach ($roots as $root) {
            $this->add($root);
        }
    }

    /**
     * @template T
     *
     * @param callable(Node): list<T> $extract
     *
     * @return list<T>
     */
    public function collect(callable $extract): array
    {
        $found = [];

        foreach ($this->nodes as $node) {
            foreach ($extract($node) as $fact) {
                $found[] = $fact;
            }
        }

        return $found;
    }

    /** NodeFinder gives the same list, but goes through a visitor and takes longer. */
    private function add(Node $node): void
    {
        $this->nodes[] = $node;

        foreach ($node->getSubNodeNames() as $name) {
            $value = $node->$name;

            if ($value instanceof Node) {
                $this->add($value);
            } elseif (\is_array($value)) {
                foreach ($value as $item) {
                    if ($item instanceof Node) {
                        $this->add($item);
                    }
                }
            }
        }
    }
}
