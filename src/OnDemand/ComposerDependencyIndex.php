<?php

declare(strict_types=1);

namespace Arkitect\OnDemand;

use Arkitect\DirectoryPatterns;
use Composer\Autoload\ClassLoader;

/**
 * Answers from the arrays Composer writes in `vendor/composer/`. The loader
 * is never registered: it is here to apply Composer's own lookup order, and
 * `findFile()` only says where a class is.
 */
final class ComposerDependencyIndex implements DependencyIndex
{
    private readonly string $vendorDir;

    private readonly ClassLoader $loader;

    /**
     * @param string $vendor where Composer installs, relative to the root
     */
    public function __construct(
        string $root,
        private readonly DirectoryPatterns $dependencies,
        private readonly DirectoryPatterns $unscanned = new DirectoryPatterns(),
        private readonly string $vendor = 'vendor',
    ) {
        // Composer's paths start from __DIR__, which has symbolic links resolved
        $this->vendorDir = realpath($root.'/'.$vendor) ?: $root.'/'.$vendor;
        $this->loader = new ClassLoader();
        $this->loader->addClassMap($this->load('autoload_classmap.php'));

        foreach ($this->load('autoload_psr4.php') as $prefix => $directories) {
            $this->loader->setPsr4($prefix, $directories);
        }

        foreach ($this->load('autoload_namespaces.php') as $prefix => $directories) {
            $this->loader->set($prefix, $directories);
        }
    }

    public function findFileOf(string $fqcn): ?string
    {
        $file = $this->loader->findFile($fqcn);

        return false === $file ? null : $this->pathFromRoot($file);
    }

    public function filesWithFunctions(): array
    {
        $paths = \array_map($this->pathFromRoot(...), array_values($this->load('autoload_files.php')));

        return array_values(array_filter($paths, static fn (?string $path) => null !== $path));
    }

    /** Null for a file that is not there, and for one the config does not count among the dependencies. */
    private function pathFromRoot(string $file): ?string
    {
        if (!str_starts_with($file, $this->vendorDir.'/') || !is_file($file)) {
            return null;
        }

        $path = $this->vendor.substr($file, \strlen($this->vendorDir));

        return $this->dependencies->contains($path) && !$this->unscanned->contains($path) ? $path : null;
    }

    /** @return array<string, mixed> */
    private function load(string $name): array
    {
        $file = $this->vendorDir.'/composer/'.$name;

        if (!is_file($file)) {
            return [];
        }

        /** @psalm-suppress UnresolvableInclude Composer wrote it, and all it does is return an array */
        return require $file;
    }
}
