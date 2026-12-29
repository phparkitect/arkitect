<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\NamespacePattern;
use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\Dependency;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;
use Arkitect\Resolve\InternalDependencies;

final class DependOnlyOnTheseNamespaces implements Constraint
{
    /** @var list<NamespacePattern> */
    private readonly array $allowed;

    private readonly InternalDependencies $internal;

    /** @param list<string> $namespaces */
    public function __construct(array $namespaces)
    {
        $this->allowed = array_map(static fn (string $n) => new NamespacePattern($n), $namespaces);
        $this->internal = new InternalDependencies();
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        $violations = [];

        foreach ($class->dependencies as $dependency) {
            if ($this->isAllowed($class, $dependency)) {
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

    private function isAllowed(ParsedClass $class, Dependency $dependency): bool
    {
        if ($this->internal->contains($dependency)) {
            return true;
        }

        // a class can always reach its own namespace without having to
        // name it in every rule that constrains it
        $ownNamespace = $class->namespaceName();

        if ('' !== $ownNamespace && (new NamespacePattern($ownNamespace))->contains($dependency->name)) {
            return true;
        }

        foreach ($this->allowed as $pattern) {
            if ($pattern->contains($dependency->name)) {
                return true;
            }
        }

        return false;
    }
}
