<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

use Arkitect\Parser\ParsedClass;

/**
 * A class whose constraint could not mean anything for it: an interface
 * cannot be final, an abstract class cannot be final either. Not a
 * violation, because there is no edit that would satisfy the rule, and not
 * an unresolved class, because nothing is missing — PHP simply doesn't
 * allow the thing being asked for.
 */
final class NotApplicableClass
{
    private function __construct(
        public readonly string $fqcn,
        public readonly string $filePath,
        public readonly int $line,
        public readonly string $detail,
    ) {
        if ('' === trim($detail)) {
            throw new \InvalidArgumentException('A not-applicable class has to name the language fact that rules the requirement out.');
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
}
