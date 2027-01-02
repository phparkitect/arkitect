<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

/**
 * PHP drops without an error the arguments a method does not declare.
 */
final class ExtraArguments
{
    /**
     * @param class-string $class
     * @param list<mixed> $arguments all those given to the method
     * @param mixed ...$example the arguments of a correct call, for the message
     */
    public static function reject(string $class, string $method, array $arguments, mixed ...$example): void
    {
        $declared = (new \ReflectionMethod($class, $method))->getNumberOfParameters();

        if (\count($arguments) <= $declared) {
            return;
        }

        $isConstructor = '__construct' === $method;
        $name = $isConstructor ? (new \ReflectionClass($class))->getShortName() : $method;

        throw new \InvalidArgumentException(\sprintf('%s: %s takes only %d %s, as in %s(%s).', self::spellAll(\array_slice($arguments, $declared)), $isConstructor ? $name : $name.'()', $declared, 1 === $declared ? 'argument' : 'arguments', $name, self::spellAll($example)));
    }

    /** @param array<mixed> $values */
    private static function spellAll(array $values): string
    {
        return implode(', ', \array_map(self::spell(...), $values));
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
