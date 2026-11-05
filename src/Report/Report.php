<?php

declare(strict_types=1);

namespace Arkitect\Report;

use Arkitect\Command\CheckResult;
use Arkitect\Parser\DuplicateClasses;
use Arkitect\Parser\ParsingErrors;

/**
 * How results leave the system. The text one is written for a human reading
 * a terminal; a machine-readable one is the reason this is an interface.
 */
interface Report
{
    public function render(CheckResult $check): string;

    /** What leaves instead, when files could not be parsed and nothing was checked. */
    public function renderParsingErrors(ParsingErrors $errors): string;

    /** What leaves instead, when a class is declared more than once and nothing was checked. */
    public function renderDuplicateClasses(DuplicateClasses $duplicates): string;
}
