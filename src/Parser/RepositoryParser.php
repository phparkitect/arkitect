<?php

declare(strict_types=1);

namespace Arkitect\Parser;

use Arkitect\DirectoryPatterns;
use Arkitect\FileSystem\FileRepository;
use Arkitect\ProjectParser;

final class RepositoryParser implements ProjectParser
{
    public function __construct(
        private readonly FileRepository $files,
        private readonly DirectoryPatterns $unscanned = new DirectoryPatterns(),
    ) {
    }

    public function parse(TargetPhpVersion $version): ParseResult
    {
        $parser = new ClassParser();
        $classes = [];
        $functions = [];
        $errors = [];

        foreach ($this->files->files() as $relativePath) {
            if ($this->unscanned->contains($relativePath)) {
                continue;
            }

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
