<?php

declare(strict_types=1);

use Arkitect\Evaluate\Constraint\Constraint;
use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\UnresolvedClass;
use Arkitect\Evaluate\UnresolvedClasses;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\ClassDependency;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;
use Arkitect\Resolve\Membership;

/** A custom constraint as a project would write it: it asks about names that are no class's ancestor. */
final class NotDependOnSubtypesOf implements Constraint
{
    public function __construct(private readonly string $target)
    {
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        $violations = [];
        $unresolved = [];

        foreach ($class->dependencies as $dependency) {
            if (!$dependency instanceof ClassDependency) {
                continue;
            }

            $name = $dependency->toString();
            $answer = $classGraph->isA($name, $this->target);

            if (Membership::Yes === $answer) {
                $violations[] = Violation::create($class, self::class, "depends on $name", $name);
            }

            if (Membership::Unknown === $answer) {
                $unresolved[$name] = UnresolvedClass::create($class, "$name cannot be checked against $this->target");
            }
        }

        return new Outcome(new Violations(...$violations), new UnresolvedClasses(...array_values($unresolved)));
    }
}
