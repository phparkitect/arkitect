<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/** One name declared in more than one place. */
final class DuplicateClass
{
    public readonly string $fqcn;

    /** @var non-empty-list<ParsedClass> */
    public readonly array $declarations;

    public function __construct(ParsedClass $first, ParsedClass $second, ParsedClass ...$more)
    {
        $declarations = [$first, $second, ...array_values($more)];

        foreach ($declarations as $declaration) {
            if ($declaration->fqcn !== $first->fqcn) {
                throw new \InvalidArgumentException(\sprintf('%s and %s are different classes, not one declared twice.', $first->fqcn, $declaration->fqcn));
            }
        }

        $this->fqcn = $first->fqcn;
        $this->declarations = $declarations;
    }
}
