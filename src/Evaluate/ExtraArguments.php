<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

/**
 * PHP drops without an error the arguments a constructor does not declare.
 */
final class ExtraArguments
{
    /**
     * To call once the declared arguments are known to be valid: the message suggests them.
     *
     * @param class-string $class
     * @param list<mixed> $arguments all those given to its constructor
     */
    public static function reject(string $class, array $arguments): void
    {
        $declared = (new \ReflectionMethod($class, '__construct'))->getNumberOfParameters();

        if (\count($arguments) <= $declared) {
            return;
        }

        $name = (new \ReflectionClass($class))->getShortName();

        throw new \InvalidArgumentException(\sprintf('%s: %s takes only %d %s, as in %s(%s).', self::spellAll(\array_slice($arguments, $declared)), $name, $declared, 1 === $declared ? 'argument' : 'arguments', $name, self::spellAll(\array_slice($arguments, 0, $declared))));
    }

    /** @param array<mixed> $values */
    private static function spellAll(array $values): string
    {
        return implode(', ', array_map(self::spell(...), $values));
    }

    private static function spell(mixed $value): string
    {
        return match (true) {
            \is_array($value) => '['.self::spellAll($value).']',
            // inside quotes PHP needs a last backslash doubled
            \is_string($value) => "'".$value.(str_ends_with($value, '\\') ? '\\' : '')."'",
            default => var_export($value, true),
        };
    }
}
