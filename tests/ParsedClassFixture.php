<?php

declare(strict_types=1);

namespace Arkitect\Tests;

use Arkitect\Parser\ClassDependency;
use Arkitect\Parser\ClassKind;
use Arkitect\Parser\Dependencies;
use Arkitect\Parser\FunctionDependency;
use Arkitect\Parser\ParsedClass;
use Arkitect\Parser\TypeReference;
use Arkitect\Parser\TypeReferences;

final class ParsedClassFixture
{
    /**
     * @param list<string>        $extends
     * @param list<string>        $implements
     * @param list<string>        $traits
     * @param list<string>        $attributes
     * @param array<string, int>  $dependencies name => the line it is referenced on, since
     *                                          dependency violations are asserted per line;
     *                                          a name ending in () is a function
     */
    public static function create(
        string $fqcn,
        array $extends = [],
        array $implements = [],
        array $traits = [],
        array $dependencies = [],
        bool $isFinal = false,
        bool $isReadonly = false,
        bool $isAbstract = false,
        ClassKind $kind = ClassKind::RegularClass,
        int $line = 7,
        string $filePath = 'src/Foo.php',
        array $attributes = [],
        ?string $docBlock = null,
    ): ParsedClass {
        return new ParsedClass(
            fqcn: $fqcn,
            line: $line,
            filePath: $filePath,
            kind: $kind,
            extends: self::references($extends, $line),
            implements: self::references($implements, $line),
            traits: self::references($traits, $line),
            dependencies: new Dependencies(
                ...\array_map(
                    static fn (string $name, int $at) => str_ends_with($name, '()')
                        ? new FunctionDependency(substr($name, 0, -2), $at)
                        : new ClassDependency($name, $at),
                    array_keys($dependencies),
                    array_values($dependencies)
                )
            ),
            attributes: self::references($attributes, $line),
            docBlock: $docBlock,
            isFinal: $isFinal,
            isReadonly: $isReadonly,
            isAbstract: $isAbstract,
        );
    }

    /** @param list<string> $names */
    private static function references(array $names, int $line): TypeReferences
    {
        return new TypeReferences(...\array_map(static fn (string $n) => new TypeReference($n, $line), $names));
    }
}
