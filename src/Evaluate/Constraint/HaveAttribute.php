<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\Fqcn;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class HaveAttribute implements Constraint
{
    private readonly string $attribute;

    public function __construct(string $attribute)
    {
        $this->attribute = (new Fqcn($attribute))->toString();
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        if ($class->attributes->contains($this->attribute)) {
            return new Outcome();
        }

        return new Outcome(new Violations(
            Violation::create(
                $class,
                self::class,
                \sprintf('does not have the attribute %s', $this->attribute),
                $this->attribute
            ),
        ));
    }
}
