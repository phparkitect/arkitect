<?php

declare(strict_types=1);

namespace Arkitect\Tests\OnDemand;

use Arkitect\OnDemand\DependencyIndex;

/**
 * @internal test double
 */
final class InMemoryDependencyIndex implements DependencyIndex
{
    /** @var list<string> */
    public array $lookedUp = [];

    /**
     * @param array<string, string> $files         fqcn => path
     * @param list<string>          $functionFiles
     */
    public function __construct(private readonly array $files = [], private readonly array $functionFiles = [])
    {
    }

    public function findFileOf(string $fqcn): ?string
    {
        $this->lookedUp[] = $fqcn;

        return $this->files[$fqcn] ?? null;
    }

    public function filesWithFunctions(): array
    {
        return $this->functionFiles;
    }
}
