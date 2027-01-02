<?php

declare(strict_types=1);

namespace Arkitect\Cli;

use Arkitect\Evaluate\DirectoryPattern;
use Arkitect\Evaluate\NamespacePattern;

/**
 * Which code is shipped and which is only for development, according to the
 * `psr-4` of `autoload` and of `autoload-dev`.
 */
final class ComposerJson
{
    private const ROOT = '';

    private readonly mixed $content;

    /** @throws \JsonException */
    public function __construct(string $json)
    {
        $this->content = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @return list<string> none when one of them is the project root, which holds the tests too */
    public function listShippedDirectories(): array
    {
        $directories = $this->readDirectories('autoload');

        return \in_array(self::ROOT, $directories, true) ? [] : self::dropNested($directories, '/');
    }

    /** @return list<string> those for development that are inside a shipped one */
    public function listDevelopmentDirectoriesAmongShipped(): array
    {
        $shipped = $this->listShippedDirectories();

        $inside = array_filter(
            $this->readDirectories('autoload-dev'),
            static fn (string $directory) => self::isBeneathOneOf($directory, $shipped, '/')
        );

        return self::dropNested($inside, '/');
    }

    /** @return list<string> without those that hold shipped code too */
    public function listDevelopmentNamespaces(): array
    {
        $shipped = $this->readNamespaces('autoload');

        $onlyDevelopment = array_filter(
            $this->readNamespaces('autoload-dev'),
            static fn (string $namespace) => [] === array_filter(
                $shipped,
                static fn (string $other) => str_starts_with($other, $namespace)
            )
        );

        return self::dropNested($onlyDevelopment, '\\');
    }

    /** @return list<string> those a config can name, and the project root */
    private function readDirectories(string $section): array
    {
        $directories = [];

        foreach ($this->readPsr4($section) as $paths) {
            foreach ((array) $paths as $path) {
                if (!\is_string($path)) {
                    continue;
                }

                $steps = array_filter(explode('/', $path), static fn (string $step) => !\in_array($step, ['', '.'], true));
                $directories[] = implode('/', $steps);
            }
        }

        return array_values(array_filter(
            $directories,
            static fn (string $directory) => self::ROOT === $directory || self::isValid(static fn () => new DirectoryPattern($directory))
        ));
    }

    /** @return list<string> those a config can name */
    private function readNamespaces(string $section): array
    {
        return array_values(array_filter(
            \array_map(\strval(...), array_keys($this->readPsr4($section))),
            static fn (string $namespace) => self::isValid(static fn () => new NamespacePattern($namespace))
        ));
    }

    /** @return array<array-key, mixed> */
    private function readPsr4(string $section): array
    {
        $autoload = \is_array($this->content) ? $this->content[$section] ?? null : null;
        $psr4 = \is_array($autoload) ? $autoload['psr-4'] ?? null : null;

        return \is_array($psr4) ? $psr4 : [];
    }

    /** @param \Closure(): object $pattern */
    private static function isValid(\Closure $pattern): bool
    {
        try {
            $pattern();

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @param array<string> $names
     *
     * @return list<string>
     */
    private static function dropNested(array $names, string $separator): array
    {
        $names = array_unique($names);

        return array_values(array_filter(
            $names,
            static fn (string $name) => !self::isBeneathOneOf($name, $names, $separator)
        ));
    }

    /** @param array<string> $others */
    private static function isBeneathOneOf(string $name, array $others, string $separator): bool
    {
        foreach ($others as $other) {
            if ($name !== $other && str_starts_with($name, rtrim($other, $separator).$separator)) {
                return true;
            }
        }

        return false;
    }
}
