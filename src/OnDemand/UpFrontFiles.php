<?php

declare(strict_types=1);

namespace Arkitect\OnDemand;

use Arkitect\DirectoryPatterns;
use Arkitect\FileSystem\FileRepository;

/**
 * The files to parse before any rule is checked: the project's own, and the
 * dependencies' functions, since a call is settled while parsing.
 */
final class UpFrontFiles implements FileRepository
{
    public function __construct(
        private readonly FileRepository $files,
        private readonly DirectoryPatterns $dependencies,
        private readonly DependencyIndex $index,
    ) {
    }

    public function files(): iterable
    {
        foreach ($this->files->files() as $path) {
            if (!$this->dependencies->contains($path)) {
                yield $path;
            }
        }

        yield from $this->index->filesWithFunctions();
    }

    public function read(string $relativePath): string
    {
        return $this->files->read($relativePath);
    }
}
