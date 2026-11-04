<?php

declare(strict_types=1);

namespace Arkitect\Command;

use Arkitect\Parser\ParsingErrors;

/**
 * Stops a run before any rule is checked: a rule over a partial parse can
 * pass for the wrong reason, and a baseline generated or pruned from one
 * would record a project that is not this one.
 */
final class UnparsableFiles extends \RuntimeException
{
    public function __construct(public readonly ParsingErrors $errors)
    {
        if (0 === \count($errors)) {
            throw new \InvalidArgumentException('Unparsable files need at least one file that could not be parsed.');
        }

        parent::__construct('Some files could not be parsed, so no rule was checked.');
    }
}
