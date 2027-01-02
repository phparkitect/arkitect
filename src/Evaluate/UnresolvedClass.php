<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

use Arkitect\Parser\ParsedClass;

/**
 * A class the run could not decide about, because resolving it needed an
 * ancestor or a trait that was never parsed.
 *
 * Deliberately not a `Violation`. A violation says the code breaks a rule;
 * this says the tool couldn't tell, which is a problem with the input — the
 * same family as `ParsingError`. Unlike it, collected rather than thrown, so
 * one undecidable class doesn't cost the report on every other. Keeping them
 * apart also keeps the baseline honest: a baseline keys on violations, so
 * folding these in would let an incomplete parse scope be accepted once and
 * then never mentioned again.
 */
final class UnresolvedClass
{
    /** What to say when no missing name is known, as when a custom constraint asked about a dependency. */
    public const REASON = 'a class it inherits from, or a trait it uses, was not found';

    /** @param list<string> $missing the names that were not found */
    private function __construct(
        public readonly string $fqcn,
        public readonly string $filePath,
        public readonly int $line,
        public readonly string $detail,
        public readonly array $missing = [],
    ) {
        if ('' === trim($detail)) {
            throw new \InvalidArgumentException('An unresolved class has to say why it could not be decided.');
        }
    }

    public static function create(ParsedClass $class, string $detail): self
    {
        return new self(
            fqcn: $class->fqcn,
            filePath: $class->filePath,
            line: $class->line,
            detail: $detail,
        );
    }

    /** @param list<string> $missing */
    public function withMissing(array $missing): self
    {
        return new self($this->fqcn, $this->filePath, $this->line, $this->detail, $missing);
    }
}
