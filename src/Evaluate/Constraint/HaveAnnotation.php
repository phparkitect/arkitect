<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Constraint;

use Arkitect\Evaluate\Outcome;
use Arkitect\Evaluate\Violation;
use Arkitect\Evaluate\Violations;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class HaveAnnotation implements Constraint
{
    private const NAME_CHARACTER = '[a-zA-Z0-9_\x80-\xff\-]';

    /** Tools prefix their own with a colon, as in `@phpcs:disable`. */
    private const VALID = '/^@'.self::NAME_CHARACTER.'+(:'.self::NAME_CHARACTER.'+)*$/D';

    public function __construct(private readonly string $annotation)
    {
        // how a class name is written depends on the imports of each file
        if (str_contains($annotation, '\\')) {
            throw new \InvalidArgumentException(\sprintf("'%s': annotations that name a class cannot be checked, only plain ones, as in '@psalm-immutable'.", $annotation));
        }

        if (1 !== preg_match(self::VALID, $annotation)) {
            throw new \InvalidArgumentException(\sprintf("'%s': annotations are written as an @ and a name alone, as in '@psalm-immutable'.", $annotation));
        }
    }

    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome
    {
        if ($this->isIn($class->docBlock ?? '')) {
            return new Outcome();
        }

        return new Outcome(new Violations(
            Violation::create(
                $class,
                self::class,
                \sprintf('does not have the annotation %s', $this->annotation),
                $this->annotation
            ),
        ));
    }

    /** An annotation opens a line of the docblock: anywhere else it is only mentioned. */
    private function isIn(string $docBlock): bool
    {
        $opening = '^\h*(?:\/\*)?\**\h*';
        $nameGoesOn = ':?'.self::NAME_CHARACTER.'|\\\\';

        return 1 === preg_match('/'.$opening.preg_quote($this->annotation, '/').'(?!'.$nameGoesOn.')/m', $docBlock);
    }
}
