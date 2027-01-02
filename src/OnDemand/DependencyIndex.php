<?php

declare(strict_types=1);

namespace Arkitect\OnDemand;

/** Where the dependencies declare things, without reading them to find out. */
interface DependencyIndex
{
    /** @return ?string the path, relative to the root, of the file expected to declare $fqcn */
    public function findFileOf(string $fqcn): ?string;

    /** @return list<string> the paths, relative to the root, of the files loaded to declare functions */
    public function filesWithFunctions(): array;
}
