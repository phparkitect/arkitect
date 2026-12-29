<?php

declare(strict_types=1);

namespace Arkitect\Resolve;

/**
 * Internal in the sense of `InternalClasses`: compiled into the PHP running
 * arkitect, extensions included.
 */
final class InternalFunctions
{
    /** @var array<string, bool> */
    private array $answers = [];

    public function contains(string $name): bool
    {
        return $this->answers[$name] ??= \function_exists($name) && (new \ReflectionFunction($name))->isInternal();
    }
}
