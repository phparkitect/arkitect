<?php

declare(strict_types=1);

namespace Arkitect\Command;

use Arkitect\Baseline;
use Arkitect\BaselineRepository;
use Arkitect\Config;
use Arkitect\Evaluate\RuleResults;
use Arkitect\Evaluate\Violations;
use Arkitect\FileSystem\FileRepository;
use Arkitect\OnDemand\DependencyIndex;
use Arkitect\OnDemand\OnDemandClassGraph;
use Arkitect\OnDemand\UnparsableDependency;
use Arkitect\Parser\DuplicateClasses;
use Arkitect\Parser\ParsedClass;
use Arkitect\Parser\ParsingErrors;
use Arkitect\ProjectParser;

/**
 * Walks a codebase through the stages and hands back what came out. Knows
 * nothing about where files come from or where results go: the parser is
 * injected, and the report is somebody else's business.
 */
final class Check
{
    public function __construct(
        private readonly ProjectParser $parser,
        private readonly BaselineRepository $baselines,
        private readonly DependencyIndex $index,
        private readonly FileRepository $files,
    ) {
    }

    public function run(Config $config): CheckResult
    {
        $parsed = $this->parser->parse($config->targetPhpVersion());

        if ([] !== $parsed->errors) {
            throw new UnparsableFiles(new ParsingErrors(...$parsed->errors));
        }

        $ownClasses = array_values(array_filter(
            $parsed->classes,
            static fn (ParsedClass $class) => !$config->dependencies()->contains($class->filePath)
        ));
        $duplicates = DuplicateClasses::among(...$ownClasses);

        if (0 !== \count($duplicates)) {
            throw new AmbiguousClasses($duplicates);
        }

        $graph = new OnDemandClassGraph($parsed->classes, $this->index, $this->files, $config->targetPhpVersion());

        $baseline = null === $config->baseline()
            ? Baseline::empty()
            : $this->baselines->read($config->baseline());

        $results = [];
        $silenced = 0;

        foreach ($config->rules() as $rule) {
            try {
                $result = $rule->check($ownClasses, $graph);
            } catch (UnparsableDependency $e) {
                throw new UnparsableFiles($e->errors);
            }

            $kept = [];

            foreach ($result->violations as $violation) {
                if ($baseline->contains($violation)) {
                    $baseline = $baseline->without($violation);
                    ++$silenced;

                    continue;
                }

                $kept[] = $violation;
            }

            $results[] = $result->withViolations(new Violations(...$kept));
        }

        return new CheckResult(
            \count($ownClasses),
            new RuleResults(...$results),
            $silenced,
            // every entry that matched nothing is still in here: each match
            // took one out, so what is left is permission for work already
            // done
            \count($baseline),
        );
    }
}
