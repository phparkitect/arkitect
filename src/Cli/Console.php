<?php

declare(strict_types=1);

namespace Arkitect\Cli;

use Arkitect\BaselineFrom1x;
use Arkitect\Command\AmbiguousClasses;
use Arkitect\Command\Check;
use Arkitect\Command\GenerateBaseline;
use Arkitect\Command\PruneBaseline;
use Arkitect\Command\UnparsableFiles;
use Arkitect\Config;
use Arkitect\FileSystem\FilesystemBaselineRepository;
use Arkitect\FileSystem\FilesystemFileRepository;
use Arkitect\OnDemand\ComposerDependencyIndex;
use Arkitect\OnDemand\UpFrontFiles;
use Arkitect\Parser\RepositoryParser;
use Arkitect\Report\GitlabReport;
use Arkitect\Report\Report;
use Arkitect\Report\TextReport;

/**
 * The driving side of the hexagon: it translates a terminal into a run and
 * a run back into a terminal, and holds no decision of its own. Everything
 * it builds is a concrete adapter — this is the composition root.
 */
final class Console
{
    private const CLEAN = 0;
    private const FAILED = 1;
    private const MISUSED = 2;

    private const DEFAULT_CONFIG = 'phparkitect.php';

    /**
     * @param list<string> $argv
     *
     * @return int the exit code
     */
    public function run(array $argv, mixed $out = \STDOUT, mixed $err = \STDERR): int
    {
        try {
            $arguments = Arguments::fromArgv($argv);

            if ($arguments->has('help')) {
                fwrite($out, $this->help());

                return self::CLEAN;
            }

            if ($arguments->has('version')) {
                fwrite($out, $this->version()."\n");

                return self::CLEAN;
            }
        } catch (\InvalidArgumentException $e) {
            fwrite($err, $e->getMessage()."\n");

            return self::MISUSED;
        }

        if ('init' === $arguments->command) {
            return $this->init($this->invocation($argv, $arguments), $out, $err);
        }

        $configPath = $arguments->value('config', self::DEFAULT_CONFIG);

        // on its own, so that what the project's code throws is not caught
        try {
            $config = $this->withBaselineFound($this->configFrom($configPath));
        } catch (InvalidConfig $e) {
            fwrite($err, $e->getMessage()."\n");

            return self::MISUSED;
        }

        try {
            $report = $this->reportFor(
                $arguments->value('format', 'text'),
                $this->invocation($argv, $arguments),
                $this->pathFromRoot($configPath, $config)
            );
        } catch (\InvalidArgumentException $e) {
            fwrite($err, $e->getMessage()."\n");

            return self::MISUSED;
        }

        if ($arguments->has('skip-baseline')) {
            $config = $config->withoutBaseline();
        }

        $files = new FilesystemFileRepository($config->root());
        $index = new ComposerDependencyIndex($config->root(), $config->dependencies(), $config->unscanned());
        $check = new Check(
            new RepositoryParser(new UpFrontFiles($files, $config->dependencies(), $index), $config->unscanned()),
            $baselines = new FilesystemBaselineRepository($config->root()),
            $index,
            $files,
        );

        try {
            return match ($arguments->command) {
                'generate-baseline' => $this->report(
                    $out,
                    \sprintf("accepted %s\n", $this->plural((new GenerateBaseline($check, $baselines))->run($config), 'violation', 'violations'))
                ),
                'prune-baseline' => $this->report(
                    $out,
                    \sprintf("dropped %s that no longer matched\n", $this->plural((new PruneBaseline($check, $baselines))->run($config), 'entry', 'entries'))
                ),
                default => $this->check($check, $config, $report, $out),
            };
        } catch (UnparsableFiles $e) {
            fwrite($out, $report->renderParsingErrors($e->errors)."\n");

            return self::FAILED;
        } catch (AmbiguousClasses $e) {
            fwrite($out, $report->renderDuplicateClasses($e->duplicates)."\n");

            return self::FAILED;
        } catch (BaselineFrom1x $e) {
            fwrite($err, \sprintf("%s\nReplace it with: %s generate-baseline\n", $e->getMessage(), $this->invocation($argv, $arguments)));

            return self::MISUSED;
        } catch (\RuntimeException $e) {
            fwrite($err, $e->getMessage()."\n");

            return self::MISUSED;
        }
    }

    private function init(string $invocation, mixed $out, mixed $err): int
    {
        if (file_exists(self::DEFAULT_CONFIG)) {
            fwrite($out, \sprintf("%s already exists, and was left as it is\n", self::DEFAULT_CONFIG));

            return self::CLEAN;
        }

        [$composerJson, $whyExamples] = $this->readComposerJson();
        $config = new StarterConfig($composerJson);

        if (false === @file_put_contents(self::DEFAULT_CONFIG, $config->toPhp())) {
            fwrite($err, \sprintf("Could not write %s in \"%s\".\n", self::DEFAULT_CONFIG, (string) getcwd()));

            return self::MISUSED;
        }

        fwrite($out, \sprintf("created %s\n\n", self::DEFAULT_CONFIG));

        $examples = $config->listExamples();

        if ([] !== $examples) {
            fwrite($out, \sprintf("%s, so correct these examples in it:\n  %s\n\n", $whyExamples, implode("\n  ", $examples)));
        }

        fwrite($out, \sprintf("to check the project, run `%s check`\n", $invocation));

        return self::CLEAN;
    }

    /** @return array{ComposerJson, string} with the reason to give for what it does not say */
    private function readComposerJson(): array
    {
        if (!is_file('composer.json')) {
            return [new ComposerJson('{}'), 'there is no composer.json here'];
        }

        try {
            $composerJson = new ComposerJson((string) @file_get_contents('composer.json'));
        } catch (\JsonException) {
            return [new ComposerJson('{}'), 'composer.json cannot be read as JSON'];
        }

        return [$composerJson, 'composer.json does not tell the code you ship from the tests'];
    }

    private function version(): string
    {
        $version = InstalledVersion::find();

        return null === $version
            ? 'PHPArkitect, run from its own source: only an installed one has a version'
            : 'PHPArkitect '.$version->toString();
    }

    private function check(Check $check, Config $config, Report $report, mixed $out): int
    {
        $result = $check->run($config);

        fwrite($out, $report->render($result)."\n");

        return $result->isClean() ? self::CLEAN : self::FAILED;
    }

    private function report(mixed $out, string $message): int
    {
        fwrite($out, $message);

        return self::CLEAN;
    }

    private function plural(int $count, string $singular, string $plural): string
    {
        return \sprintf('%d %s', $count, 1 === $count ? $singular : $plural);
    }

    /**
     * A baseline sitting at the conventional name is used without being
     * declared, which is what makes `generate-baseline` then `check` work
     * with nothing in between. Only when it is actually there: a path in
     * the config must exist, a convention is allowed not to.
     */
    private function withBaselineFound(Config $config): Config
    {
        if (null !== $config->baseline()) {
            return $config;
        }

        return is_file($config->root().'/'.Config::DEFAULT_BASELINE)
            ? $config->withBaseline(Config::DEFAULT_BASELINE)
            : $config;
    }

    /**
     * How to invoke arkitect again, for a suggested command the reader can
     * copy out of the output: argv[0] as it was typed, and `--config` when
     * it was given, since a run that needed it needs it again. The grammar
     * takes options in any order, so this goes in front of a subcommand.
     *
     * @param list<string> $argv
     */
    private function invocation(array $argv, Arguments $arguments): string
    {
        $invocation = $argv[0] ?? 'arkitect';

        return $arguments->has('config')
            ? \sprintf('%s --config=%s', $invocation, $arguments->value('config', ''))
            : $invocation;
    }

    private function reportFor(string $format, string $invocation, string $configPath): Report
    {
        return match ($format) {
            'text' => new TextReport($invocation),
            'gitlab' => new GitlabReport($configPath),
            default => throw new \InvalidArgumentException(\sprintf('Unknown format "%s". Expected text or gitlab.', $format)),
        };
    }

    /** Like every other path in a report; as it was typed when it is outside the root. */
    private function pathFromRoot(string $path, Config $config): string
    {
        $root = (string) realpath($config->root()).\DIRECTORY_SEPARATOR;
        $absolute = (string) realpath($path);

        return str_starts_with($absolute, $root) ? substr($absolute, \strlen($root)) : $path;
    }

    /**
     * The config file is PHP that returns a Config, so loading it runs the
     * user's own code — which is why this lives on the driving side and not
     * behind a port.
     */
    private function configFrom(string $path): Config
    {
        if (!is_file($path)) {
            throw new InvalidConfig(\sprintf('No config at "%s". Point --config at one, or write it there.', $path));
        }

        try {
            $config = require $path;
        } catch (\Throwable $e) {
            throw InvalidConfig::fromError($e, $path) ?? $e;
        }

        if (!$config instanceof Config) {
            throw new InvalidConfig(\sprintf('"%s" has to return a Config, and returned %s.', $path, get_debug_type($config)));
        }

        return $config;
    }

    private function help(): string
    {
        return <<<'HELP'
            arkitect [command] [options]

              init                create a phparkitect.php to start from
              check               report violations (the default)
              generate-baseline   accept every violation there is now
              prune-baseline      drop entries that no longer match anything

              --config=PATH       where the config is (default: phparkitect.php)
              --format=NAME       text (the default) or gitlab
              --skip-baseline     ignore the baseline, default one included
              --help              this
              --version           the installed version

            HELP;
    }
}
