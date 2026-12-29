<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/**
 * A call to a function by name. Written without a namespace inside one,
 * `config()` means `App\Domain\config` if that exists and the global
 * `config` otherwise, so no single file says which: `$name` holds the
 * first until resolveAmong() has seen every function the project declares.
 */
final class FunctionDependency extends Dependency
{
    public function __construct(
        string $name,
        int $line,
        private readonly bool $fallsBackToGlobal = false,
    ) {
        parent::__construct($name, $line);
    }

    public function resolveAmong(DeclaredFunctions $declared): self
    {
        if (!$this->fallsBackToGlobal) {
            return $this;
        }

        $name = $declared->contains($this->name) ? $this->name : (new Fqcn($this->name))->shortName();

        return new self($name, $this->line);
    }

    public function toString(): string
    {
        return $this->name.'()';
    }
}
