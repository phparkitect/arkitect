<?php

declare(strict_types=1);

namespace Arkitect\Tests;

use Arkitect\OnDemand\OnDemandClassGraph;
use Arkitect\Parser\ParsedClass;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Resolve\ClassGraph;
use Arkitect\Tests\FileSystem\InMemoryFileRepository;
use Arkitect\Tests\OnDemand\InMemoryDependencyIndex;

final class ClassGraphFixture
{
    /** These classes, and no dependency to read. */
    public static function create(ParsedClass ...$classes): ClassGraph
    {
        return new OnDemandClassGraph(
            array_values($classes),
            new InMemoryDependencyIndex(),
            new InMemoryFileRepository(),
            TargetPhpVersion::create('8.5')
        );
    }
}
