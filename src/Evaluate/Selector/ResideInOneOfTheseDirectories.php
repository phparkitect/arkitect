<?php

declare(strict_types=1);

namespace Arkitect\Evaluate\Selector;

use Arkitect\DirectoryPatterns;
use Arkitect\Parser\ParsedClass;
use Arkitect\Resolve\ClassGraph;

final class ResideInOneOfTheseDirectories implements Selector
{
    private readonly DirectoryPatterns $patterns;

    /** @param list<string> $directories */
    public function __construct(array $directories)
    {
        $this->patterns = new DirectoryPatterns(...$directories);
    }

    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection
    {
        return $this->patterns->contains($class->filePath) ? Selection::Yes : Selection::No;
    }
}
