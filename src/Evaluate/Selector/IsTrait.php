<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Parser\ClassKind;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class IsTrait implements Selector
{
    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return ClassKind::Trait === $class->kind ? Selection::Yes : Selection::No;
    }
}
