<?php

declare(strict_types=1);

namespace Arkitect\OnDemand;

use Arkitect\Parser\ParsingError;
use Arkitect\Parser\ParsingErrors;

/** An answer given without the file could be wrong, so there is none. */
final class UnparsableDependency extends \RuntimeException
{
    public readonly ParsingErrors $errors;

    public function __construct(ParsingError $first, ParsingError ...$others)
    {
        $this->errors = new ParsingErrors($first, ...$others);

        parent::__construct(\sprintf('%s: %s', $first->filePath, $first->message));
    }
}
