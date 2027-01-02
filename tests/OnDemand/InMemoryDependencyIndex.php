<?php

declare(strict_types=1);

namespace Arkitect\Tests\OnDemand;

use Arkitect\OnDemand\DependencyIndex;
use Arkitect\Parser\ClassParser;
use Arkitect\Parser\TargetPhpVersion;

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

    /** @param array<string, string> $contents path => source; the first file under vendor/ to declare a class is its file */
    public static function fromFiles(array $contents): self
    {
        $files = [];

        foreach ($contents as $path => $content) {
            if (str_starts_with($path, 'vendor/')) {
                foreach ((new ClassParser())->parse($content, $path, TargetPhpVersion::create('8.5'))->classes as $class) {
                    $files[$class->fqcn] ??= $path;
                }
            }
        }

        return new self($files);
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
