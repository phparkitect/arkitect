<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\ExtraArguments;
use Arkitect\Evaluate\NamePatterns;
use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class MatchOneOfTheseNames implements Constraint
{
    private readonly NamePatterns $patterns;

    /** @param list<string> $patterns */
    public function __construct(array $patterns)
    {
        ExtraArguments::reject(self::class, __FUNCTION__, \func_get_args(), ['*Controller', '*Action']);

        if ([] === $patterns) {
            throw new \InvalidArgumentException("MatchOneOfTheseNames([]): give at least one pattern, as in ['*Controller', '*Action'].");
        }

        $this->patterns = new NamePatterns(...$patterns);
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        if ($this->patterns->matches($class->shortName())) {
            return new Outcome();
        }

        return new Outcome(new Violations(
            Violation::create(
                $class,
                self::class,
                \sprintf('does not have a name matching %s', implode(' or ', $this->patterns->toStrings())),
                $this->key()
            ),
        ));
    }

    /** Sorted, so that reordering the patterns in a config keeps its baseline valid. */
    private function key(): string
    {
        $patterns = $this->patterns->toStrings();
        sort($patterns);

        return implode(', ', $patterns);
    }
}
