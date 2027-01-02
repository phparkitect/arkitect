<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

use Arkitect\Evaluate\Constraint\Constraint;
use Arkitect\Evaluate\Selector\Selection;
use Arkitect\Evaluate\Selector\Selectors;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/**
 * Selectors decide which classes the rule is about; the constraint decides
 * what those classes must satisfy; the reason is what the report says when
 * they don't. With no selectors the rule is about every class it is given.
 *
 * Written through the DSL — `Rule::allClasses()->that(...)->should(...)
 * ->because(...)` — which is what guarantees every instance has all three.
 * `except()` takes named classes away from the rule before any of that.
 */
final class Rule
{
    public function __construct(
        private readonly Selectors $selectors,
        private readonly Constraint $constraint,
        public readonly string $because,
        private readonly ExcludedClasses $excluded = new ExcludedClasses(),
    ) {
        // the DSL makes because() unskippable, but only this makes it say
        // something: a rule whose report reads "because " explains nothing
        if ('' === trim($because)) {
            throw new \InvalidArgumentException('A rule needs a reason: it is what the report gives someone who has to fix the violation.');
        }
    }

    public static function allClasses(): AllClasses
    {
        return new AllClasses();
    }

    /** @param list<ParsedClass> $classes */
    public function check(array $classes, ClassGraph $classGraph): RuleResult
    {
        $selected = 0;
        $checked = 0;
        $violations = [];
        $unresolved = [];
        $notApplicable = [];
        $present = [];

        foreach ($classes as $class) {
            $present[] = $class->fqcn;

            // before everything else, including the unresolved branch: a
            // class the rule was written not to be about has nothing to say
            if ($this->excluded->contains($class->fqcn)) {
                continue;
            }

            $selection = $this->select($class, $classGraph);

            if (Selection::Unresolved === $selection) {
                // not checked and not skipped: we couldn't tell whether this
                // rule is even about it, and either guess would be silent
                $unresolved[] = UnresolvedClass::create($class, 'cannot be matched against this rule')
                    ->withMissing($classGraph->findMissingAncestors($class->fqcn));

                continue;
            }

            if (Selection::No === $selection) {
                continue;
            }

            ++$selected;

            $outcome = $this->constraint->evaluate($class, $classGraph);

            // selected but never judged: the constraint cannot mean anything
            // for this class, so it counts towards neither side of the answer
            if (\count($outcome->notApplicable) > 0) {
                foreach ($outcome->notApplicable as $skipped) {
                    $notApplicable[] = $skipped;
                }

                continue;
            }

            ++$checked;

            foreach ($outcome->violations as $violation) {
                $violations[] = $violation;
            }

            foreach ($outcome->unresolved as $unresolvedClass) {
                $unresolved[] = $unresolvedClass->withMissing($classGraph->findMissingAncestors($class->fqcn));
            }
        }

        return new RuleResult(
            $this->because,
            $selected,
            $checked,
            new Violations(...$violations),
            new UnresolvedClasses(...$unresolved),
            new NotApplicableClasses(...$notApplicable),
            $this->excluded->findMissingFrom($present),
        );
    }

    /**
     * Selectors are combined with and, so one No settles it — even if another
     * selector couldn't decide, since the rule is not about this class either
     * way. Unresolved only survives when nothing else ruled the class out.
     */
    private function select(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        $unresolved = false;

        foreach ($this->selectors as $selector) {
            $selection = $selector->matches($class, $classGraph);

            if (Selection::No === $selection) {
                return Selection::No;
            }

            if (Selection::Unresolved === $selection) {
                $unresolved = true;
            }
        }

        return $unresolved ? Selection::Unresolved : Selection::Yes;
    }
}
