<?php

declare(strict_types=1);

namespace Arkitect\Parser;

use Arkitect\FileSystem\FileRepository;
use Arkitect\ProjectParser;

final class RepositoryParser implements ProjectParser
{
    public function __construct(
        private readonly FileRepository $files,
    ) {
    }

    public function parse(TargetPhpVersion $version): ParseResult
    {
        $parser = new ClassParser();
        $classes = [];
        $functions = [];
        $errors = [];

        foreach ($this->files->files() as $relativePath) {
            try {
                $content = $this->files->read($relativePath);
            } catch (\RuntimeException $e) {
                $errors[] = new ParsingError($relativePath, $e->getMessage());
                continue;
            }

            $result = $parser->parse($content, $relativePath, $version);
            $classes = [...$classes, ...$result->classes];
            $functions = [...$functions, ...$result->functions];
            $errors = [...$errors, ...$result->errors];
        }

        $declared = new DeclaredFunctions(...$functions);
        $classes = array_map(static fn (ParsedClass $class) => $class->resolveFunctionsAmong($declared), $classes);

        return new ParseResult($classes, $functions, $errors);
    }
}
