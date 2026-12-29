<?php

declare(strict_types=1);

namespace Arkitect\Parser;

final class ParseResult
{
    /**
     * @param list<ParsedClass>   $classes
     * @param list<string>        $functions the name of every function declared, methods excluded
     * @param list<ParsingError>  $errors
     */
    public function __construct(
        public readonly array $classes,
        public readonly array $functions,
        public readonly array $errors,
    ) {
    }
}
