<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Parser\ClassKind;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/** Leaves out interfaces too: they are already abstract. */
final class IsNotAbstract implements Selector
{
    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return $class->isAbstract || ClassKind::Interface === $class->kind ? Selection::No : Selection::Yes;
    }
}
