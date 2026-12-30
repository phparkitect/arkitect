<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\NamespacePatterns;
use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\ClassDependency;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/**
 * NotDependOnTheseNamespaces reads its arguments as namespaces, so a class
 * that must not be reached is named here instead.
 */
final class NotDependOnTheseClasses implements Constraint
{
    private readonly NamespacePatterns $forbidden;

    /** @param list<string> $classes */
    public function __construct(array $classes)
    {
        $this->forbidden = new NamespacePatterns(...$classes);
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        $violations = [];

        foreach ($class->dependencies as $dependency) {
            if (!$dependency instanceof ClassDependency || !$this->forbidden->matches($dependency->name)) {
                continue;
            }

            $violations[] = Violation::createAt(
                $class,
                $dependency,
                self::class,
                \sprintf('depends on %s', $dependency->toString())
            );
        }

        return new Outcome(new Violations(...$violations));
    }
}
