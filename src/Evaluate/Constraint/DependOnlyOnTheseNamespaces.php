<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\ExtraArguments;
use Arkitect\Evaluate\NamespacePatterns;
use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\Dependency;
use Arkitect\Parser\Fqcn;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;
use Arkitect\Resolve\InternalDependencies;

final class DependOnlyOnTheseNamespaces implements Constraint
{
    private readonly NamespacePatterns $allowed;

    private readonly InternalDependencies $internal;

    /** @param list<string> $namespaces */
    public function __construct(array $namespaces)
    {
        ExtraArguments::reject(self::class, __FUNCTION__, \func_get_args(), ['App\Domain\\', 'App\Shared\\']);

        $this->allowed = new NamespacePatterns(...$namespaces);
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

        return $this->isInOwnNamespace($class, $dependency) || $this->allowed->contains($dependency->name);
    }

    /** The global namespace is nobody's own. */
    private function isInOwnNamespace(ParsedClass $class, Dependency $dependency): bool
    {
        $namespace = (new Fqcn($dependency->name))->namespaceName();

        return '' !== $namespace && $namespace === $class->namespaceName();
    }
}
