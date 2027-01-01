<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\ExtraArguments;
use Arkitect\Evaluate\NamePatterns;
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
    private readonly NamePatterns $forbidden;

    /** @param list<string> $functions */
    public function __construct(array $functions)
    {
        ExtraArguments::reject(self::class, __FUNCTION__, \func_get_args(), ['dd', 'dump']);

        $this->forbidden = new NamePatterns(...$functions);
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        $violations = [];

        foreach ($class->dependencies as $dependency) {
            if (!$dependency instanceof FunctionDependency || !$this->forbidden->matches($dependency->name)) {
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
