<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/** Leaves out enums too: they are already final. */
final class IsNotFinal implements Selector
{
    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return $class->isFinal ? Selection::No : Selection::Yes;
    }
}
