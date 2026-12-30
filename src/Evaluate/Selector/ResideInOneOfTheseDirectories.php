<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\Evaluate\DirectoryPattern;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

/**
 * A class written in any of the listed directories. Selectors combine with
 * and, so one rule about several directories needs this to avoid repeating
 * the rule with the same constraint and reason.
 */
final class ResideInOneOfTheseDirectories implements Selector
{
    /** @var list<DirectoryPattern> */
    private readonly array $patterns;

    /** @param list<string> $directories */
    public function __construct(array $directories)
    {
        $this->patterns = array_map(static fn (string $d) => new DirectoryPattern($d), $directories);
    }

    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        foreach ($this->patterns as $pattern) {
            if ($pattern->contains($class->filePath)) {
                return Selection::Yes;
            }
        }

        return Selection::No;
    }
}
