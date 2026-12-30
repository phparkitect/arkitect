<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\ClassKind;
use Arkitect\Parser\Fqcn;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;
use Arkitect\Resolve\Membership;

/**
 * The trait itself passes, so it can live beside the classes a rule is about.
 */
final class HaveTrait implements Constraint
{
    private readonly string $trait;

    public function __construct(
        string $trait,
        private readonly Depth $depth = Depth::Transitive,
    ) {
        $this->trait = (new Fqcn($trait))->toString();
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        if (ClassKind::Interface === $class->kind) {
            return Outcome::notApplicable($class, 'an interface cannot use a trait');
        }

        if (Depth::Direct === $this->depth) {
            return $class->traits->contains($this->trait)
                ? new Outcome()
                : $this->violation($class, \sprintf('does not directly use the trait %s', $this->trait));
        }

        if ($class->fqcn === $this->trait) {
            return new Outcome();
        }

        return match ($classGraph->usesTrait($class->fqcn, $this->trait)) {
            Membership::Yes => new Outcome(),
            Membership::No => $this->violation($class, \sprintf('does not use the trait %s', $this->trait)),
            Membership::Unknown => Outcome::unresolved($class, \sprintf(
                'cannot be checked against %s',
                $this->trait
            )),
        };
    }

    private function violation(ParsedClass $class, string $detail): Outcome
    {
        return new Outcome(new Violations(Violation::create($class, self::class, $detail, $this->trait)));
    }
}
