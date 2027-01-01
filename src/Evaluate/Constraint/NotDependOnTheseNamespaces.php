<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\ExtraArguments;
use Arkitect\Evaluate\NamespacePatterns;
use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/**
 * Not the negation of DependOnlyOnTheseNamespaces: that one lists what is
 * permitted and forbids the rest, this one lists what is forbidden and
 * says nothing about the rest. Neither implies the other, so both exist.
 */
final class NotDependOnTheseNamespaces implements Constraint
{
    private readonly NamespacePatterns $forbidden;

    /** @param list<string> $namespaces */
    public function __construct(array $namespaces)
    {
        ExtraArguments::reject(self::class, __FUNCTION__, \func_get_args(), ['App\Domain\\', 'App\Infra\\']);

        $this->forbidden = new NamespacePatterns(...$namespaces);
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        $violations = [];

        foreach ($class->dependencies as $dependency) {
            if (!$this->forbidden->contains($dependency->name)) {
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
