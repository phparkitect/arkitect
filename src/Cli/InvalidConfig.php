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

        $place = self::findPlace($error);
        $call = self::findCallInConfig($error, $configPath);

        $text = self::format($place).': '.$message;

        if (null !== $call && $call !== $place) {
            $text .= "\n  called from ".self::format($call);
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

        // PHP adds the caller only to the errors about an argument
        if ($error instanceof \TypeError
            && 1 === preg_match('/^(.+), called in (.+) on line \d+$/s', $message, $matches)
            && !self::isArkitect($matches[2])) {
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
        foreach (self::listPlaces($error) as $place) {
            if (!self::isArkitect($place[0])) {
                return $place;
            }
        }

        return [$error->getFile(), $error->getLine()];
    }

    /** @return array{string, int}|null */
    private static function findCallInConfig(\Throwable $error, string $configPath): ?array
    {
        $configFile = realpath($configPath);
        $call = null;

        foreach (self::listPlaces($error) as $place) {
            if ($place[0] === $configFile) {
                $call = $place;
            }
        }

        return $call;
    }

    /** @return list<array{string, int}> where the error was raised, then the calls that led there */
    private static function listPlaces(\Throwable $error): array
    {
        $places = [[$error->getFile(), $error->getLine()]];

        foreach ($error->getTrace() as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $places[] = [$frame['file'], $frame['line']];
            }
        }

        return $places;
    }

    private static function isArkitect(string $file): bool
    {
        return str_starts_with($file, \dirname(__DIR__).\DIRECTORY_SEPARATOR);
    }

    /** @param array{string, int} $place */
    private static function format(array $place): string
    {
        [$file, $line] = $place;
        $directory = getcwd();

        if (false !== $directory && str_starts_with($file, $directory.\DIRECTORY_SEPARATOR)) {
            $file = substr($file, \strlen($directory) + 1);
        }

        return \sprintf('%s:%d', $file, $line);
    }
}
