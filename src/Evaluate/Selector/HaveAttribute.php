<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Parser\Fqcn;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class HaveAttribute implements Selector
{
    private readonly string $attribute;

    public function __construct(string $attribute)
    {
        $this->attribute = (new Fqcn($attribute))->toString();
    }

    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return $class->attributes->contains($this->attribute) ? Selection::Yes : Selection::No;
    }
}
