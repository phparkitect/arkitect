<?php

declare(strict_types=1);

namespace Arkitect\Command;

use Arkitect\Evaluate\RuleResults;
use Arkitect\Evaluate\Violations;

final class CheckResult
{
    public function __construct(
        public readonly int $classesChecked,
        public readonly RuleResults $ruleResults,
        public readonly int $baselined = 0,
        public readonly int $staleBaselineEntries = 0,
    ) {
    }

    /** Every violation the run found, with the rules they came from flattened away. */
    public function allViolations(): Violations
    {
        $violations = [];

        foreach ($this->ruleResults as $result) {
            foreach ($result->violations as $violation) {
                $violations[] = $violation;
            }
        }

        return new Violations(...$violations);
    }

    /**
     * An unresolved class counts against the run: something went
     * unlooked-at, and a green result would say otherwise.
     */
    public function isClean(): bool
    {
        foreach ($this->ruleResults as $result) {
            if (0 !== \count($result->violations) || !$result->isConclusive()) {
                return false;
            }
        }

        return true;
    }
}
