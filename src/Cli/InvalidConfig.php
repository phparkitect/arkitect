<?php

declare(strict_types=1);

namespace Arkitect\Cli;

/**
 * A config that cannot be used because of what is written in it.
 */
final class InvalidConfig extends \RuntimeException
{
    /**
     * Null unless the error is certainly a mistake in the config: any other
     * could be a bug, and needs its stack trace to be found.
     */
    public static function fromError(\Throwable $error, string $configPath): ?self
    {
        $message = self::findMistake($error);

        if (null === $message) {
            return null;
        }

        [$file, $line] = self::findPlace($error);
        [$configFile, $configLine] = self::findPlaceInConfig($error, $configPath) ?? [$file, $line];

        $text = \sprintf('%s:%d: %s', self::shorten($file), $line, $message);

        if ([$configFile, $configLine] !== [$file, $line]) {
            $text .= \sprintf("\n  called from %s:%d", self::shorten($configFile), $configLine);
        }

        return new self($text, 0, $error);
    }

    private static function findMistake(\Throwable $error): ?string
    {
        $message = $error->getMessage();

        if (!self::isArkitect($error->getFile())) {
            return str_starts_with($message, 'Class "Arkitect\\') && str_ends_with($message, '" not found') ? $message : null;
        }

        if ($error instanceof \InvalidArgumentException) {
            return $message;
        }

        // PHP adds the caller only to the errors about an argument, and the
        // first frame is the call that passed it
        $caller = $error->getTrace()[0]['file'] ?? null;

        if ($error instanceof \TypeError
            && null !== $caller
            && !self::isArkitect($caller)
            && 1 === preg_match('/^(.+), called in .+ on line \d+$/s', $message, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Where the user wrote the mistake, which is the last call before
     * arkitect's own code when the error was raised in there.
     *
     * @return array{string, int}
     */
    private static function findPlace(\Throwable $error): array
    {
        if (self::isArkitect($error->getFile())) {
            foreach ($error->getTrace() as $frame) {
                if (isset($frame['file'], $frame['line']) && !self::isArkitect($frame['file'])) {
                    return [$frame['file'], $frame['line']];
                }
            }
        }

        return [$error->getFile(), $error->getLine()];
    }

    /** @return array{string, int}|null null when nothing in the config was being called */
    private static function findPlaceInConfig(\Throwable $error, string $configPath): ?array
    {
        $place = null;

        foreach ($error->getTrace() as $frame) {
            if (isset($frame['file'], $frame['line']) && $frame['file'] === realpath($configPath)) {
                $place = [$frame['file'], $frame['line']];
            }
        }

        return $place;
    }

    private static function isArkitect(string $file): bool
    {
        return str_starts_with($file, \dirname(__DIR__).\DIRECTORY_SEPARATOR);
    }

    private static function shorten(string $file): string
    {
        $directory = getcwd();

        return false !== $directory && str_starts_with($file, $directory.\DIRECTORY_SEPARATOR)
            ? substr($file, \strlen($directory) + 1)
            : $file;
    }
}
