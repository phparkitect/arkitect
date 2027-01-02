<?php

declare(strict_types=1);

// php tools/class-graph-comparison/compare.php CONFIG
//
// Checks the same rules with ParsedClassGraph and with OnDemandClassGraph, each
// in a process of its own so that the peak memory is its own, and prints what
// differs.

use Arkitect\Config;
use Arkitect\FileSystem\FileRepository;
use Arkitect\FileSystem\FilesystemFileRepository;
use Arkitect\OnDemand\ComposerDependencyIndex;
use Arkitect\OnDemand\OnDemandClassGraph;
use Arkitect\OnDemand\UpFrontFiles;
use Arkitect\Parser\DuplicateClasses;
use Arkitect\Parser\ParsedClass;
use Arkitect\Parser\RepositoryParser;
use Arkitect\Resolve\ParsedClassGraph;

require __DIR__.'/../../vendor/autoload.php';

ini_set('memory_limit', '-1');

/** Keeps the path of every file read. */
final class RecordedFiles implements FileRepository
{
    /** @var array<string, true> */
    public array $read = [];

    public function __construct(private readonly FileRepository $files)
    {
    }

    public function files(): iterable
    {
        return $this->files->files();
    }

    public function read(string $relativePath): string
    {
        $this->read[$relativePath] = true;

        return $this->files->read($relativePath);
    }
}

function check(Config $config, string $mode): array
{
    $start = hrtime(true);
    $files = new RecordedFiles(new FilesystemFileRepository($config->root()));
    $index = new ComposerDependencyIndex($config->root(), $config->dependencies(), $config->unscanned());
    $upFront = 'parsed' === $mode ? $files : new UpFrontFiles($files, $config->dependencies(), $index);

    $parsed = (new RepositoryParser($upFront, $config->unscanned()))->parse($config->targetPhpVersion());
    $own = array_values(array_filter(
        $parsed->classes,
        static fn (ParsedClass $class) => !$config->dependencies()->contains($class->filePath)
    ));
    $graph = 'parsed' === $mode
        ? new ParsedClassGraph(...$parsed->classes)
        : new OnDemandClassGraph($parsed->classes, $index, $files, $config->targetPhpVersion());
    $parsedAt = hrtime(true);

    $rules = [];

    foreach ($config->rules() as $rule) {
        $result = $rule->check($own, $graph);
        $violations = $unresolved = [];

        foreach ($result->violations as $violation) {
            $violations[] = "$violation->fqcn:$violation->line $violation->detail";
        }

        foreach ($result->unresolved as $class) {
            $unresolved[] = "$class->fqcn:$class->line $class->detail";
        }

        $rules[] = [
            'because' => $result->because,
            'selected' => $result->selected,
            'violations' => $violations,
            'undecided' => $unresolved,
        ];
    }

    return [
        'rules' => $rules,
        'stops the run' => [
            'unparsable files' => array_values(array_unique(array_map(static fn ($error) => $error->filePath, $parsed->errors))),
            'duplicate classes' => count(DuplicateClasses::among(...$parsed->classes)->involving(...$own)),
        ],
        'own classes' => count($own),
        'seconds, parsing' => round(($parsedAt - $start) / 1e9, 2),
        'seconds, rules' => round((hrtime(true) - $parsedAt) / 1e9, 2),
        'seconds' => round((hrtime(true) - $start) / 1e9, 2),
        'peak MB' => round(memory_get_peak_usage() / 1e6),
        'dependency files read' => count(array_filter(array_keys($files->read), $config->dependencies()->contains(...))),
    ];
}

[, $configPath, $mode] = $argv + [1 => 'phparkitect.php', 2 => null];

if (null !== $mode) {
    echo json_encode(check(require $configPath, $mode), \JSON_THROW_ON_ERROR);

    exit;
}

$results = [];

foreach (['parsed', 'on-demand'] as $mode) {
    $json = (string) shell_exec(implode(' ', array_map(escapeshellarg(...), [\PHP_BINARY, __FILE__, $configPath, $mode])));
    $results[$mode] = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
}

foreach ($results['parsed']['rules'] as $i => $parsed) {
    $onDemand = $results['on-demand']['rules'][$i];
    echo $parsed['because'], "\n";

    foreach (['violations', 'undecided'] as $kind) {
        printf("  %-10s parsed %5d, on demand %5d\n", $kind, count($parsed[$kind]), count($onDemand[$kind]));

        foreach (array_diff($parsed[$kind], $onDemand[$kind]) as $line) {
            echo "    only parsed:    $line\n";
        }

        foreach (array_diff($onDemand[$kind], $parsed[$kind]) as $line) {
            echo "    only on demand: $line\n";
        }
    }

    printf("  %-10s parsed %5d, on demand %5d\n", 'selected', $parsed['selected'], $onDemand['selected']);
}

foreach ($results as $mode => $result) {
    unset($result['rules']);
    echo "\n$mode ", json_encode($result, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES), "\n";
}
