<?php

declare(strict_types=1);

namespace Arkitect\OnDemand;

use Arkitect\Parser\ParsingError;

/** Stops the run, as an unparsable file does today: an answer given without it could be wrong. */
final class UnparsableDependency extends \RuntimeException
{
    public function __construct(public readonly ParsingError $error)
    {
        parent::__construct(\sprintf('%s: %s', $error->filePath, $error->message));
    }
}
