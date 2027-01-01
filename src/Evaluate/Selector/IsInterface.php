<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Parser\ClassKind;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class IsInterface implements Selector
{
    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return ClassKind::Interface === $class->kind ? Selection::Yes : Selection::No;
    }
}
