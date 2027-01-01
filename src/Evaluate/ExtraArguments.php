<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

/**
 * PHP drops without an error the arguments a constructor does not declare.
 */
final class ExtraArguments
{
    /**
     * To call once the list is known to be valid: the message suggests it.
     *
     * @param class-string $class
     * @param array<mixed> $arguments all those given to its constructor, which takes only a list
     */
    public static function reject(string $class, array $arguments): void
    {
        if (\count($arguments) <= 1) {
            return;
        }

        $name = (new \ReflectionClass($class))->getShortName();
        $list = array_shift($arguments);

        throw new \InvalidArgumentException(\sprintf('%s: %s takes only one list, as in %s(%s).', self::spellAll($arguments), $name, $name, self::spell($list)));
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
