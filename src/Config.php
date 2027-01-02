<?php

declare(strict_types=1);

namespace Arkitect;

use Arkitect\Evaluate\ExtraArguments;
use Arkitect\Evaluate\Rule;
use Arkitect\Evaluate\Rules;
use Arkitect\Evaluate\UnexplainedRule;
use Arkitect\Parser\TargetPhpVersion;

/**
 * What the user writes, and the only place that answers "what is this run
 * about".
 *
 * Holds what the user declared. Everything under the root is parsed, except
 * the directories declared as not to be scanned; which of those classes
 * rules may judge is the dependency directories, `vendor` unless the project
 * says otherwise.
 *
 * Immutable, like everything else that is built up a piece at a time here,
 * and the `with` prefix is what says so: a `phparkitect.php` that writes
 * `$config->withBaseline(...)` and drops the result has lost it, and a name
 * reading as a command would have hidden that.
 */
final class Config
{
    /**
     * Where a baseline goes when nobody says: `generate-baseline` writes
     * here, and a `check` with none declared uses this one if it is there.
     * A declared path is still required to exist — a guess is not.
     */
    public const DEFAULT_BASELINE = 'phparkitect-baseline.json';

    private function __construct(
        private readonly string $root,
        private readonly Rules $rules,
        private readonly TargetPhpVersion $targetPhpVersion,
        private readonly DirectoryPatterns $dependencies,
        private readonly DirectoryPatterns $unscanned,
        private readonly ?string $baseline,
    ) {
    }

    public static function create(string $root): self
    {
        if (!is_dir($root)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a directory.', $root));
        }

        return new self(
            root: $root,
            rules: new Rules(),
            // unset means the interpreter running arkitect, which is what nearly
            // every project wants and what #650 says to pin when it isn't
            targetPhpVersion: TargetPhpVersion::current(),
            dependencies: new DirectoryPatterns('vendor'),
            unscanned: new DirectoryPatterns(),
            baseline: null,
        );
    }

    public function root(): string
    {
        return $this->root;
    }

    public function rules(): Rules
    {
        return $this->rules;
    }

    /** The version of PHP the *analysed* project targets, not the one running us. */
    public function targetPhpVersion(): TargetPhpVersion
    {
        return $this->targetPhpVersion;
    }

    /** The directories holding code the project did not write. */
    public function dependencies(): DirectoryPatterns
    {
        return $this->dependencies;
    }

    /** The directories left out of the run altogether. */
    public function unscanned(): DirectoryPatterns
    {
        return $this->unscanned;
    }

    /** Relative to the root, and null when the project keeps no baseline. */
    public function baseline(): ?string
    {
        return $this->baseline;
    }

    /** @param list<Rule> $rules */
    public function add(array $rules): self
    {
        foreach ($rules as $index => $rule) {
            /** @psalm-suppress DocblockTypeContradiction PHP does not check the phpdoc, and a config can pass anything */
            if ($rule instanceof UnexplainedRule) {
                throw new \InvalidArgumentException(\sprintf("rule %d must end with its reason, as in ->because('...')", $index + 1));
            }
        }

        return new self(
            root: $this->root,
            rules: $this->rules->with(...$rules),
            targetPhpVersion: $this->targetPhpVersion,
            dependencies: $this->dependencies,
            unscanned: $this->unscanned,
            baseline: $this->baseline,
        );
    }

    public function withBaseline(string $path): self
    {
        return new self(
            root: $this->root,
            rules: $this->rules,
            targetPhpVersion: $this->targetPhpVersion,
            dependencies: $this->dependencies,
            unscanned: $this->unscanned,
            baseline: $path,
        );
    }

    /** For the commands that need to see what a baseline is currently hiding. */
    public function withoutBaseline(): self
    {
        return new self(
            root: $this->root,
            rules: $this->rules,
            targetPhpVersion: $this->targetPhpVersion,
            dependencies: $this->dependencies,
            unscanned: $this->unscanned,
            baseline: null,
        );
    }

    public function withTargetPhpVersion(string $version): self
    {
        return new self(
            root: $this->root,
            rules: $this->rules,
            targetPhpVersion: TargetPhpVersion::create($version),
            dependencies: $this->dependencies,
            unscanned: $this->unscanned,
            baseline: $this->baseline,
        );
    }

    /**
     * Replaces the default rather than adding to it, so `vendor` is written
     * out again when a monorepo adds its per-package one beside it: a list
     * that reads as the whole answer is one a reader can check against the
     * tree.
     *
     * @param list<string> $directories
     */
    public function withDependencies(array $directories): self
    {
        ExtraArguments::reject(self::class, __FUNCTION__, \func_get_args(), ['vendor', 'tools']);

        return new self(
            root: $this->root,
            rules: $this->rules,
            targetPhpVersion: $this->targetPhpVersion,
            dependencies: new DirectoryPatterns(...$directories),
            unscanned: $this->unscanned,
            baseline: $this->baseline,
        );
    }

    /**
     * For files that must not be read at all, such as a fixture that is
     * broken on purpose. Code the project depends on belongs in
     * `withDependencies()` instead: rules can still follow inheritance
     * through it there, and cannot here.
     *
     * @param list<string> $directories
     */
    public function withoutScanning(array $directories): self
    {
        ExtraArguments::reject(self::class, __FUNCTION__, \func_get_args(), ['var/cache', 'tests/fixtures']);

        return new self(
            root: $this->root,
            rules: $this->rules,
            targetPhpVersion: $this->targetPhpVersion,
            dependencies: $this->dependencies,
            unscanned: new DirectoryPatterns(...$directories),
            baseline: $this->baseline,
        );
    }
}
