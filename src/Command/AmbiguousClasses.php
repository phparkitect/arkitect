<?php

declare(strict_types=1);

namespace Arkitect\Command;

use Arkitect\Parser\DuplicateClasses;

/**
 * Stops a run before any rule is checked: with two declarations of one
 * name, every answer about that class depends on which file was read last.
 */
final class AmbiguousClasses extends \RuntimeException
{
    public function __construct(public readonly DuplicateClasses $duplicates)
    {
        if (0 === \count($duplicates)) {
            throw new \InvalidArgumentException('Ambiguous classes need at least one class declared more than once.');
        }

        parent::__construct('Some classes are declared more than once, so no rule was checked.');
    }
}
