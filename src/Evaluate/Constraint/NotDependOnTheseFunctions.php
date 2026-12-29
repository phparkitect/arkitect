<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\NamespacePattern;
use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\FunctionDependency;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/**
 * Names are written without parentheses: `dd`, `App\Legacy\*`. PHP's own
 * functions can be forbidden too.
 */
final class NotDependOnTheseFunctions implements Constraint
{
    /** @var list<NamespacePattern> */
    private readonly array $forbidden;

    /** @param list<string> $functions */
    public function __construct(array $functions)
    {
        $this->forbidden = array_map(static fn (string $f) => new NamespacePattern($f), $functions);
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        $violations = [];

        foreach ($class->dependencies as $dependency) {
            if (!$dependency instanceof FunctionDependency || !$this->isForbidden($dependency->name)) {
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

    private function isForbidden(string $dependency): bool
    {
        foreach ($this->forbidden as $pattern) {
            if ($pattern->matches($dependency)) {
                return true;
            }
        }

        return false;
    }
}
