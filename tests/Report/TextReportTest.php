<?php

declare(strict_types=1);

namespace Arkitect\Tests\Report;

use Arkitect\Command\CheckResult;
use Arkitect\Evaluate\Constraint;
use Arkitect\Evaluate\Rule;
use Arkitect\Evaluate\RuleResults;
use Arkitect\Evaluate\Selector;
use Arkitect\Parser\ClassKind;
use Arkitect\Parser\DuplicateClasses;
use Arkitect\Parser\ParsingError;
use Arkitect\Parser\ParsingErrors;
use Arkitect\Report\TextReport;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class TextReportTest extends TestCase
{
    /**
     * The reason is the group's title, so it is read once instead of being
     * repeated on every violation the way v1 does — and file:line leads each
     * line, because that is the part terminals and IDEs make clickable.
     */
    public function test_violations_are_grouped_under_the_reason_for_the_rule(): void
    {
        $classes = [
            ParsedClassFixture::create('App\Domain\Order', isFinal: false, line: 12, filePath: 'src/Domain/Order.php'),
            ParsedClassFixture::create('App\Domain\Invoice', isFinal: false, line: 8, filePath: 'src/Domain/Invoice.php'),
        ];

        $report = $this->render($classes, [
            Rule::allClasses()
                ->that(new Selector\ResideInNamespace('App\Domain\\'))
                ->should(new Constraint\IsFinal())
                ->because('domain objects are not meant to be extended'),
        ]);

        self::assertSame(<<<'OUT'
            ✗ domain objects are not meant to be extended
                src/Domain/Invoice.php:8  is not final
                src/Domain/Order.php:12   is not final

            2 classes, 1 rule, 2 violations in 1 rule
            OUT, $report);
    }

    /**
     * Two runs over the same code have to produce the same bytes, or every
     * diff of the output and every baseline becomes noise.
     */
    public function test_violations_are_ordered_by_file_then_line(): void
    {
        $classes = [
            ParsedClassFixture::create('App\Z', isFinal: false, line: 30, filePath: 'src/Z.php'),
            ParsedClassFixture::create('App\A', isFinal: false, line: 90, filePath: 'src/A.php'),
            ParsedClassFixture::create('App\M', isFinal: false, line: 5, filePath: 'src/M.php'),
        ];

        $report = $this->render($classes, [
            Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons'),
        ]);

        preg_match_all('/src\/\w+\.php:\d+/', $report, $matches);
        self::assertSame(['src/A.php:90', 'src/M.php:5', 'src/Z.php:30'], $matches[0]);
    }

    public function test_the_lines_of_one_file_are_ordered_as_numbers(): void
    {
        $class = ParsedClassFixture::create('App\A', dependencies: ['App\Infra\Http' => 10, 'App\Infra\Db' => 7], filePath: 'src/A.php');

        $report = $this->render([$class], [
            Rule::allClasses()->should(new Constraint\NotDependOnTheseNamespaces(['App\Infra\\']))->because('reasons'),
        ]);

        preg_match_all('/src\/\w+\.php:\d+/', $report, $matches);
        self::assertSame(['src/A.php:7', 'src/A.php:10'], $matches[0]);
    }

    /**
     * Ten green lines would hide the two red ones. The summary already says
     * everything was checked.
     */
    public function test_a_rule_that_passes_is_not_printed(): void
    {
        $classes = [ParsedClassFixture::create('App\Order', isFinal: true)];

        $report = $this->render($classes, [
            Rule::allClasses()->should(new Constraint\IsFinal())->because('everything is final'),
        ]);

        self::assertStringNotContainsString('everything is final', $report);
        self::assertSame('✓ 1 class, 1 rule, no violations', $report);
    }

    /**
     * A setup problem, not an architectural one, so it is kept apart from the
     * violations and says what to do about it.
     */
    public function test_unresolved_classes_are_reported_apart_with_a_hint(): void
    {
        $class = ParsedClassFixture::create(
            'App\Api\Controller',
            extends: ['Vendor\NeverParsed'],
            line: 10,
            filePath: 'src/Api/Controller.php'
        );

        $report = $this->render([$class], [
            Rule::allClasses()->should(new Constraint\IsA('App\Contract'))->because('reasons'),
        ]);

        self::assertStringContainsString('! could not check 1 class', $report);
        self::assertStringContainsString(
            'src/Api/Controller.php:10  cannot be checked against App\Contract: Vendor\NeverParsed not found',
            $report
        );
        self::assertStringContainsString('withoutScanning()', $report);
        self::assertStringEndsWith("\n\n1 class, 1 rule, no violations", $report);
    }

    /**
     * What to check is the same for every one of them, so it is said once at
     * the top and not repeated down the list.
     */
    public function test_the_hint_is_not_repeated_on_every_line(): void
    {
        $report = $this->render([
            ParsedClassFixture::create('App\A', extends: ['Vendor\Gone'], filePath: 'src/A.php'),
            ParsedClassFixture::create('App\B', extends: ['Vendor\Gone'], filePath: 'src/B.php'),
        ], [
            Rule::allClasses()->should(new Constraint\IsA('App\Contract'))->because('reasons'),
        ]);

        self::assertStringContainsString('! could not check 2 classes', $report);
        // a fragment the head's own line break cannot split, so the count
        // means what it says and not where the wrapping happens to fall
        self::assertSame(1, substr_count($report, 'withoutScanning()'));
        self::assertStringContainsString('src/A.php', $report);
        self::assertStringContainsString('src/B.php', $report);
    }

    public function test_a_class_left_unresolved_by_two_rules_is_counted_once(): void
    {
        $report = $this->render([ParsedClassFixture::create('App\A', extends: ['Vendor\Gone'])], [
            Rule::allClasses()->should(new Constraint\IsA('App\Contract'))->because('reasons'),
            Rule::allClasses()->should(new Constraint\IsA('App\Other'))->because('other reasons'),
        ]);

        self::assertStringContainsString('! could not check 1 class,', $report);
        self::assertSame(2, substr_count($report, 'Vendor\Gone not found'));
    }

    public function test_a_rule_that_selected_nothing_is_called_out(): void
    {
        $report = $this->render([ParsedClassFixture::create('App\Order', isFinal: true)], [
            Rule::allClasses()
                ->that(new Selector\ResideInNamespace('App\Nowhere\\'))
                ->should(new Constraint\IsFinal())
                ->because('nothing lives here'),
        ]);

        self::assertSame(<<<'OUT'
            ! "nothing lives here" matched no classes

            1 class, 1 rule, no violations
            OUT, $report);
    }

    public function test_a_config_without_rules_is_called_out(): void
    {
        $report = $this->render([ParsedClassFixture::create('App\Order')], []);

        self::assertSame(<<<'OUT'
            ! the config has no rules, so nothing was checked: add some with add()

            1 class, 0 rules, no violations
            OUT, $report);
    }

    public function test_a_rule_that_could_check_nothing_is_called_out(): void
    {
        $report = $this->render([ParsedClassFixture::create('App\Repo', kind: ClassKind::Interface)], [
            Rule::allClasses()->should(new Constraint\IsFinal())->because('all final'),
        ]);

        self::assertSame(<<<'OUT'
            ! "all final" checks nothing: its should() cannot apply to any of the classes it selects
                src/Foo.php:7  an interface cannot be final

            1 class, 1 rule, no violations
            OUT, $report);
    }

    public function test_the_classes_a_rule_cannot_apply_to_are_listed_without_failing_the_run(): void
    {
        $report = $this->render([
            ParsedClassFixture::create('App\Order', isFinal: true, filePath: 'src/Order.php', line: 3),
            ParsedClassFixture::create('App\Repo', kind: ClassKind::Interface, filePath: 'src/Repo.php', line: 3),
            ParsedClassFixture::create('App\Base', isAbstract: true, filePath: 'src/Base.php', line: 3),
        ], [
            Rule::allClasses()->should(new Constraint\IsFinal())->because('the domain is final'),
        ]);

        self::assertSame(<<<'OUT'
            ! "the domain is final" cannot apply to 2 of the 3 classes it selects:
              narrow its that() to leave them out
                src/Base.php:3  an abstract class cannot be final
                src/Repo.php:3  an interface cannot be final

            ✓ 3 classes, 1 rule, no violations
            OUT, $report);
    }

    public function test_one_class_a_rule_cannot_apply_to_is_said_in_the_singular(): void
    {
        $report = $this->render([
            ParsedClassFixture::create('App\Order', isFinal: true),
            ParsedClassFixture::create('App\Repo', kind: ClassKind::Interface),
        ], [
            Rule::allClasses()->should(new Constraint\IsFinal())->because('all final'),
        ]);

        self::assertStringContainsString("cannot apply to 1 of the 2 classes it selects:\n  narrow its that() to leave it out\n", $report);
    }

    public function test_narrowing_the_rule_removes_the_warning(): void
    {
        $report = $this->render([
            ParsedClassFixture::create('App\Order', isFinal: true),
            ParsedClassFixture::create('App\Repo', kind: ClassKind::Interface),
            ParsedClassFixture::create('App\Base', isAbstract: true),
        ], [
            Rule::allClasses()
                ->that(new Selector\IsClass())
                ->andThat(new Selector\IsNotAbstract())
                ->should(new Constraint\IsFinal())
                ->because('all final'),
        ]);

        self::assertSame('✓ 3 classes, 1 rule, no violations', $report);
    }

    public function test_an_exclusion_no_class_answers_to_is_called_out(): void
    {
        $report = $this->render([ParsedClassFixture::create('App\\Order', isFinal: true)], [
            Rule::allClasses()
                ->except(['App\\Ordr'])
                ->should(new Constraint\IsFinal())
                ->because('all final'),
        ]);

        self::assertStringContainsString('! "all final" excludes App\\Ordr, which no class answers to', $report);
    }

    public function test_stale_baseline_entries_name_the_command_that_drops_them(): void
    {
        $check = new CheckResult(1, new RuleResults(), 0, 3);

        $report = (new TextReport())->render($check);

        self::assertStringContainsString('! 3 violations in the baseline look fixed — run `arkitect prune-baseline` to remove them', $report);
    }

    public function test_one_stale_entry_is_said_in_the_singular(): void
    {
        $report = (new TextReport())->render(new CheckResult(1, new RuleResults(), 0, 1));

        self::assertStringContainsString('! 1 violation in the baseline looks fixed — run `arkitect prune-baseline` to remove it', $report);
    }

    public function test_a_baseline_with_nothing_stale_says_nothing(): void
    {
        $report = (new TextReport())->render(new CheckResult(1, new RuleResults(), 2, 0));

        self::assertStringNotContainsString('prune-baseline', $report);
    }

    public function test_files_that_could_not_be_parsed_say_no_rule_was_checked(): void
    {
        $report = (new TextReport())->renderParsingErrors(new ParsingErrors(new ParsingError('src/Broken.php', 'syntax error')));

        self::assertStringContainsString('! could not parse 1 file, so no rule was checked', $report);
        self::assertStringContainsString('src/Broken.php', $report);
    }

    public function test_the_copies_of_each_class_are_listed_together(): void
    {
        $report = (new TextReport())->renderDuplicateClasses(DuplicateClasses::among(
            ParsedClassFixture::create('App\\Order', filePath: 'src/Order.php', line: 3),
            ParsedClassFixture::create('App\\Invoice', filePath: 'src/Invoice.php', line: 4),
            ParsedClassFixture::create('App\\Order', filePath: 'lib/Order.php', line: 5),
            ParsedClassFixture::create('App\\Invoice', filePath: 'lib/Invoice.php', line: 6),
        ));

        self::assertSame(
            "! 2 classes declared more than once, so no rule was checked\n".
            "    lib/Invoice.php:6  App\\Invoice\n".
            "    src/Invoice.php:4  App\\Invoice\n".
            "\n".
            "    lib/Order.php:5  App\\Order\n".
            "    src/Order.php:3  App\\Order\n".
            "\n".
            "  If these files are dependencies, they are being checked as if they were\n".
            "  the project's own code. In the config, list every directory that holds\n".
            "  dependencies, vendor included:\n".
            "    ->withDependencies(['vendor', 'packages/*/vendor'])\n".
            "  Otherwise, rename or delete one of them, or leave its directory out in\n".
            "  the config:\n".
            "    ->withoutScanning(['build'])",
            $report
        );
    }

    /** @param list<\Arkitect\Parser\ParsedClass> $classes */
    private function render(array $classes, array $rules): string
    {
        $graph = ClassGraphFixture::create(...$classes);
        $results = \array_map(static fn (Rule $rule) => $rule->check($classes, $graph), $rules);

        return (new TextReport())->render(
            new CheckResult(\count($classes), new RuleResults(...$results))
        );
    }
}
