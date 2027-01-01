<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Parser\ClassKind;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/** What is declared with `class`, abstract classes included. */
final class IsClass implements Selector
{
    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return ClassKind::RegularClass === $class->kind ? Selection::Yes : Selection::No;
    }
}
