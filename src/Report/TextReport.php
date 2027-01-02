<?php

declare(strict_types=1);

namespace Arkitect\Report;

use Arkitect\Command\CheckResult;
use Arkitect\Evaluate\RuleResults;
use Arkitect\Parser\DuplicateClasses;
use Arkitect\Parser\ParsingErrors;

/**
 * Written for the run that fails; a clean run is one line.
 *
 * `file:line` leads every line because that is the part terminals and IDEs
 * turn into a link, and the order is deterministic because the baseline
 * will depend on it. The rest of the reasoning is in ARCHITECTURE.md.
 */
final class TextReport implements Report
{
    /**
     * How arkitect was invoked, so a suggested command can be copied out of
     * the output and run. `vendor/bin/arkitect` for a composer install, a
     * path for a phar — guessing one name would be wrong for the others.
     */
    public function __construct(private readonly string $invocation = 'arkitect')
    {
    }

    public function render(CheckResult $check): string
    {
        $sections = array_filter([
            $this->violations($check->ruleResults),
            $this->unresolved($check->ruleResults),
            $this->skippedClasses($check->ruleResults),
            $this->missingRules($check),
            $this->uselessRules($check->ruleResults),
            $this->staleBaseline($check),
            $this->summary($check),
        ], static fn (string $section) => '' !== $section);

        return implode("\n\n", $sections);
    }

    public function renderParsingErrors(ParsingErrors $errors): string
    {
        $lines = [];
        $files = [];
        foreach ($errors as $error) {
            $lines[] = [$error->filePath, $error->message];
            $files[$error->filePath] = true;
        }

        if ([] === $lines) {
            return '';
        }

        // one broken file can carry several errors, and the count is of files
        return \sprintf(
            "! could not parse %s, so no rule was checked\n%s",
            $this->plural(\count($files), 'file', 'files'),
            $this->aligned($lines)
        );
    }

    public function renderDuplicateClasses(DuplicateClasses $duplicates): string
    {
        $groups = [];
        foreach ($duplicates as $duplicate) {
            $lines = [];
            foreach ($duplicate->declarations as $declaration) {
                $lines[] = [\sprintf('%s:%d', $declaration->filePath, $declaration->line), $duplicate->fqcn];
            }

            // one group per class, so its copies sit next to each other
            // rather than wherever their paths sort
            $groups[$duplicate->fqcn] = $this->aligned($lines);
        }

        if ([] === $groups) {
            return '';
        }

        ksort($groups);

        return \sprintf(
            "! %s declared more than once, so no rule was checked\n%s\n\n"
            ."  If these files are dependencies, they are being checked as if they were\n"
            ."  the project's own code. In the config, list every directory that holds\n"
            ."  dependencies, vendor included:\n"
            ."    ->withDependencies(['vendor', 'packages/*/vendor'])\n"
            ."  Otherwise, rename or delete one of them, or leave its directory out in\n"
            ."  the config:\n"
            ."    ->withoutScanning(['build'])",
            $this->plural(\count($duplicates), 'class', 'classes'),
            implode("\n\n", $groups)
        );
    }

    private function violations(RuleResults $results): string
    {
        $groups = [];

        foreach ($results as $result) {
            if (0 === \count($result->violations)) {
                continue;
            }

            $lines = [];
            foreach ($result->violations as $violation) {
                // no class name: file:line already identifies it, and on real
                // paths the repeated FQCN was two thirds of every line
                $lines[] = [
                    \sprintf('%s:%d', $violation->filePath, $violation->line),
                    $violation->detail,
                ];
            }

            $groups[] = \sprintf("✗ %s\n%s", $result->because, $this->aligned($lines));
        }

        return implode("\n\n", $groups);
    }

    private function unresolved(RuleResults $results): string
    {
        $lines = [];
        $classes = [];

        foreach ($results as $result) {
            foreach ($result->unresolved as $unresolved) {
                $classes[$unresolved->fqcn] = true;
                $lines[] = [
                    \sprintf('%s:%d', $unresolved->filePath, $unresolved->line),
                    [] === $unresolved->missing
                        ? $unresolved->detail
                        : \sprintf('%s: %s not found', $unresolved->detail, implode(', ', $unresolved->missing)),
                ];
            }
        }

        if ([] === $lines) {
            return '';
        }

        return \sprintf(
            "! could not check %s, because a class or trait needed to decide was not\n"
            ."  found. Check that its package is installed, and that withoutScanning() does\n"
            ."  not leave it out. If Composer does not know where it is, say so under\n"
            ."  \"autoload-dev\" in composer.json, then run composer dump-autoload:\n"
            ."    \"classmap\": [\"vendor/acme/package/src\"]\n%s",
            $this->plural(\count($classes), 'class', 'classes'),
            $this->aligned($lines)
        );
    }

    private function skippedClasses(RuleResults $results): string
    {
        $groups = [];

        foreach ($results as $result) {
            $skipped = \count($result->notApplicable);

            if (0 === $skipped) {
                continue;
            }

            $head = $result->judgedNothing()
                ? \sprintf('! "%s" checks nothing: its should() cannot apply to any of the classes it selects', $result->because)
                : \sprintf(
                    "! \"%s\" cannot apply to %d of the %s it selects:\n  narrow its that() to leave %s out",
                    $result->because,
                    $skipped,
                    $this->plural($result->selected, 'class', 'classes'),
                    1 === $skipped ? 'it' : 'them'
                );

            $lines = [];
            foreach ($result->notApplicable as $class) {
                $lines[] = [\sprintf('%s:%d', $class->filePath, $class->line), $class->detail];
            }

            $groups[] = $head."\n".$this->aligned($lines);
        }

        return implode("\n\n", $groups);
    }

    private function missingRules(CheckResult $check): string
    {
        return $check->hasNoRules()
            ? '! the config has no rules, so nothing was checked: add some with add()'
            : '';
    }

    /**
     * Two ways a rule can look like it protects something while protecting
     * nothing. Separate from each other because each one is fixed somewhere
     * else: the that(), the except().
     */
    private function uselessRules(RuleResults $results): string
    {
        $lines = [];

        foreach ($results as $result) {
            if ([] !== $result->missingExclusions) {
                $lines[] = \sprintf(
                    '! "%s" excludes %s, which no class answers to',
                    $result->because,
                    implode(', ', $result->missingExclusions)
                );
            }

            if ($result->matchedNothing()) {
                $lines[] = \sprintf('! "%s" matched no classes', $result->because);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * A baseline keeps permission for work already done until someone
     * prunes it, and nobody runs a command they have not heard of. Said on
     * every check, which is the only moment the count is known.
     *
     * It says what the count means and not how it was arrived at: "matched
     * nothing" is how the baseline found out, "look fixed" is what the
     * reader has to act on. `look` and not `are`, because what is known is
     * that the violation no longer occurs — the rule may have changed, or
     * the file may be gone.
     */
    private function staleBaseline(CheckResult $check): string
    {
        $count = $check->staleBaselineEntries;

        if (0 === $count) {
            return '';
        }

        // written out rather than inflected: two sentences read better than
        // one with three conditional words in it
        return 1 === $count
            ? \sprintf('! 1 violation in the baseline looks fixed — run `%s prune-baseline` to remove it', $this->invocation)
            : \sprintf('! %d violations in the baseline look fixed — run `%s prune-baseline` to remove them', $count, $this->invocation);
    }

    private function summary(CheckResult $check): string
    {
        $violations = 0;
        $failingRules = 0;

        foreach ($check->ruleResults as $result) {
            $found = \count($result->violations);
            $violations += $found;
            $failingRules += $found > 0 ? 1 : 0;
        }

        $counts = \sprintf(
            '%s, %s',
            $this->plural($check->classesChecked, 'class', 'classes'),
            $this->plural(\count($check->ruleResults), 'rule', 'rules')
        );

        // a silenced count only makes sense next to the ones that were not
        $baselined = $check->baselined > 0
            ? \sprintf(', %d baselined', $check->baselined)
            : '';

        if (0 === $violations) {
            return \sprintf('%s%s, no violations%s', $check->isClean() ? '✓ ' : '', $counts, $baselined);
        }

        return \sprintf(
            '%s, %s in %s%s',
            $counts,
            $this->plural($violations, 'violation', 'violations'),
            $this->plural($failingRules, 'rule', 'rules'),
            $baselined
        );
    }

    /**
     * Sorted by the first column, which is `file:line`, so the order is the
     * same on every run: naturally, or line 10 would precede line 7. Padded
     * to the widest entry in this group only — one long path elsewhere
     * shouldn't push every other line across.
     *
     * @param non-empty-list<array{string, string}> $lines
     */
    private function aligned(array $lines): string
    {
        usort($lines, static fn (array $a, array $b) => strnatcmp($a[0], $b[0]) ?: $a <=> $b);

        $width = max(\array_map(static fn (array $line) => \strlen($line[0]), $lines));

        return implode("\n", \array_map(
            static fn (array $line) => \sprintf('    %s  %s', str_pad($line[0], $width), $line[1]),
            $lines
        ));
    }

    private function plural(int $count, string $singular, string $plural): string
    {
        return \sprintf('%d %s', $count, 1 === $count ? $singular : $plural);
    }
}
