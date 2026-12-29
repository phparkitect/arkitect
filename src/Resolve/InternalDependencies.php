<?php

declare(strict_types=1);

namespace Arkitect\Resolve;

use Arkitect\Parser\Dependency;
use Arkitect\Parser\FunctionDependency;

/** Dependencies on PHP itself, whichever kind of thing they name. */
final class InternalDependencies
{
    private readonly InternalClasses $classes;

    private readonly InternalFunctions $functions;

    public function __construct()
    {
        $this->classes = new InternalClasses();
        $this->functions = new InternalFunctions();
    }

    public function contains(Dependency $dependency): bool
    {
        return $dependency instanceof FunctionDependency
            ? $this->functions->contains($dependency->name)
            : $this->classes->contains($dependency->name);
    }
}
