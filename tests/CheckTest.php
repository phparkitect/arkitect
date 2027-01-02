<?php

declare(strict_types=1);

namespace Arkitect\Tests;

use Arkitect\Baseline;
use Arkitect\Command\AmbiguousClasses;
use Arkitect\Command\Check;
use Arkitect\Command\CheckResult;
use Arkitect\Command\UnparsableFiles;
use Arkitect\Config;
use Arkitect\Evaluate\Constraint;
use Arkitect\Evaluate\Rule;
use Arkitect\Evaluate\Selector;
use Arkitect\Evaluate\Violations;
use Arkitect\OnDemand\UpFrontFiles;
use Arkitect\Parser\RepositoryParser;
use Arkitect\Tests\FileSystem\InMemoryBaselineRepository;
use Arkitect\Tests\FileSystem\InMemoryFileRepository;
use Arkitect\Tests\OnDemand\InMemoryDependencyIndex;
use PHPUnit\Framework\TestCase;

/**
 * The first test that runs every stage together. It needs no disk because
 * file access is a port, which is what that port was for.
 */
final class CheckTest extends TestCase
{
    public function test_a_codebase_that_satisfies_its_rules_comes_back_clean(): void
    {
        $result = $this->check(
            ['src/Order.php' => "<?php\nnamespace App\\Domain;\nfinal class Order {}\n"],
            Rule::allClasses()
                ->that(new Selector\ResideInNamespace('App\Domain\\'))
                ->should(new Constraint\IsFinal())
                ->because('domain objects are not meant to be extended')
        );

        self::assertTrue($result->isClean());
        self::assertSame(1, $result->classesChecked);
    }

    public function test_a_violation_travels_from_source_to_result(): void
    {
        $result = $this->check(
            ['src/Order.php' => "<?php\nnamespace App\\Domain;\nclass Order {}\n"],
            Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons')
        );

        self::assertFalse($result->isClean());

        $violation = iterator_to_array(iterator_to_array($result->ruleResults)[0]->violations)[0];
        self::assertSame('App\Domain\Order', $violation->fqcn);
        self::assertSame('src/Order.php', $violation->filePath);
        self::assertSame(3, $violation->line);
    }

    /**
     * The reason vendor/ is parsed at all: the project class only resolves
     * because its parent was read, and the parent is not itself judged.
     */
    public function test_dependencies_resolve_without_being_checked(): void
    {
        $result = $this->check([
            'src/Handler.php' => "<?php\nnamespace App;\nfinal class Handler extends \\Acme\\Base {}\n",
            'vendor/acme/Base.php' => "<?php\nnamespace Acme;\nclass Base implements Contract {}\n",
            'vendor/acme/Contract.php' => "<?php\nnamespace Acme;\ninterface Contract {}\n",
        ], Rule::allClasses()->should(new Constraint\IsA('Acme\Contract'))->because('reasons'));

        self::assertTrue($result->isClean());
        self::assertSame(1, $result->classesChecked);
    }

    public function test_a_file_that_cannot_be_parsed_stops_the_run_before_any_rule(): void
    {
        try {
            $this->check(
                ['src/Broken.php' => '<?php class {{{ broken', 'src/Order.php' => "<?php\nnamespace App;\nclass Order {}\n"],
                Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons')
            );
            self::fail('the run went ahead over a file it could not parse');
        } catch (UnparsableFiles $e) {
            self::assertSame(
                ['src/Broken.php'],
                array_values(array_unique(\array_map(static fn ($e) => $e->filePath, iterator_to_array($e->errors))))
            );
        }
    }

    public function test_a_class_a_dependency_also_declares_does_not_stop_the_run(): void
    {
        $result = $this->check(
            [
                'src/Order.php' => "<?php\nnamespace App;\nfinal class Order {}\n",
                'vendor/acme/Order.php' => "<?php\nnamespace App;\nclass Order {}\n",
            ],
            Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons')
        );

        self::assertTrue($result->isClean());
        self::assertSame(1, $result->classesChecked);
    }

    public function test_a_broken_dependency_stops_the_run_only_when_a_rule_reaches_it(): void
    {
        $repository = (new InMemoryFileRepository())
            ->withFile('src/Handler.php', "<?php\nnamespace App;\nfinal class Handler extends \\Acme\\Base {}\n")
            ->withFile('vendor/acme/Base.php', '<?php class {{{ broken');
        $config = Config::create(__DIR__);
        $index = new InMemoryDependencyIndex(['Acme\Base' => 'vendor/acme/Base.php']);
        $parser = new RepositoryParser(new UpFrontFiles($repository, $config->dependencies(), $index));
        $check = new Check($parser, new InMemoryBaselineRepository(), $index, $repository);

        $clean = $check->run($config->add([Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons')]));

        self::assertTrue($clean->isClean());

        $this->expectException(UnparsableFiles::class);

        $check->run($config->add([Rule::allClasses()->should(new Constraint\IsA('Acme\Contract'))->because('reasons')]));
    }

    public function test_a_class_declared_in_two_files_of_the_project_stops_the_run(): void
    {
        $this->expectException(AmbiguousClasses::class);

        $this->check(
            [
                'src/Order.php' => "<?php\nnamespace App;\nclass Order {}\n",
                'src/OrderCopy.php' => "<?php\nnamespace App;\nclass Order {}\n",
            ],
            Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons')
        );
    }

    public function test_a_class_declared_twice_by_dependencies_does_not_stop_the_run(): void
    {
        $result = $this->check([
            'src/Handler.php' => "<?php\nnamespace App;\nclass Handler extends \\Acme\\Base {}\n",
            'vendor/acme/Base.php' => "<?php\nnamespace Acme;\nclass Base implements Contract {}\n",
            'vendor/acme/stubs/Base.php' => "<?php\nnamespace Acme;\nclass Base {}\n",
            'vendor/acme/Contract.php' => "<?php\nnamespace Acme;\ninterface Contract {}\n",
        ], Rule::allClasses()->should(new Constraint\IsA('Acme\Contract'))->because('reasons'));

        self::assertTrue($result->isClean());
        self::assertSame(1, $result->classesChecked);
    }

    public function test_both_branches_of_a_condition_are_checked(): void
    {
        $result = $this->check(
            ['src/Order.php' => "<?php\nnamespace App;\nif (\\PHP_VERSION_ID >= 80400) {\n    final class Order {}\n} else {\n    class Order {}\n}\n"],
            Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons')
        );

        self::assertCount(1, $result->allViolations());
        self::assertSame(6, iterator_to_array($result->allViolations())[0]->line);
    }

    /**
     * What a baseline is for: the violation that was there when the project
     * adopted arkitect stays quiet, and one introduced afterwards does not.
     */
    public function test_a_baselined_violation_is_silenced_and_a_new_one_is_not(): void
    {
        $files = [
            'src/Old.php' => "<?php\nnamespace App;\nclass Old {}\n",
            'src/New.php' => "<?php\nnamespace App;\nclass NewOne {}\n",
        ];
        $rule = Rule::allClasses()->should(new Constraint\IsFinal())->because('everything is final');

        $everything = $this->check($files, $rule);
        self::assertCount(2, iterator_to_array($everything->ruleResults)[0]->violations);

        $known = Baseline::of(new Violations(...array_filter(
            iterator_to_array(iterator_to_array($everything->ruleResults)[0]->violations),
            static fn ($violation) => 'App\Old' === $violation->fqcn
        )));

        $result = $this->check($files, $rule, $known);

        self::assertSame(1, $result->baselined);
        self::assertFalse($result->isClean());

        $left = iterator_to_array(iterator_to_array($result->ruleResults)[0]->violations);
        self::assertCount(1, $left);
        self::assertSame('App\NewOne', $left[0]->fqcn);
    }

    public function test_a_run_with_everything_baselined_is_clean(): void
    {
        $files = ['src/Old.php' => "<?php\nnamespace App;\nclass Old {}\n"];
        $rule = Rule::allClasses()->should(new Constraint\IsFinal())->because('everything is final');

        $known = Baseline::of(iterator_to_array($this->check($files, $rule)->ruleResults)[0]->violations);

        $result = $this->check($files, $rule, $known);

        self::assertTrue($result->isClean());
        self::assertSame(1, $result->baselined);
    }

    public function test_one_more_use_of_an_accepted_dependency_is_reported(): void
    {
        $rule = Rule::allClasses()
            ->should(new Constraint\NotDependOnTheseNamespaces(['App\Infra\\']))
            ->because('the domain does not reach into infrastructure');
        $before = ['src/Order.php' => "<?php\nnamespace App;\nuse App\\Infra\\Db;\nclass Order {\n    function load(Db \$db): Db { return \$db; }\n}\n"];
        $after = ['src/Order.php' => "<?php\nnamespace App;\nuse App\\Infra\\Db;\nclass Order {\n    function load(Db \$db): Db { return \$db; }\n    function save(Db \$db): void {}\n}\n"];

        $known = Baseline::of(iterator_to_array($this->check($before, $rule)->ruleResults)[0]->violations);
        $result = $this->check($after, $rule, $known);

        self::assertSame(2, $result->baselined);
        self::assertCount(1, iterator_to_array($result->ruleResults)[0]->violations);
    }

    public function test_an_excluded_class_is_left_out_of_a_whole_run(): void
    {
        $result = $this->check(
            [
                'src/Order.php' => "<?php\nnamespace App;\nclass Order {}\n",
                'src/Invoice.php' => "<?php\nnamespace App;\nclass Invoice {}\n",
            ],
            Rule::allClasses()->except(['App\Order'])->should(new Constraint\IsFinal())->because('reasons')
        );

        self::assertCount(1, $result->allViolations());
        self::assertSame('App\Invoice', iterator_to_array($result->allViolations())[0]->fqcn);
    }

    /**
     * `Check` rebuilds each RuleResult to apply the baseline, and a rebuild
     * that forgets a channel loses it on every real run while every unit
     * test on Rule still passes.
     */
    public function test_a_missing_exclusion_survives_the_baseline_pass(): void
    {
        $result = $this->check(
            ['src/Order.php' => "<?php\nnamespace App;\nfinal class Order {}\n"],
            Rule::allClasses()->except(['App\Ordr'])->should(new Constraint\IsFinal())->because('reasons')
        );

        self::assertSame(['App\Ordr'], iterator_to_array($result->ruleResults)[0]->missingExclusions);
    }

    /**
     * An entry that matched nothing is permission for work already done,
     * and the count is only knowable here — once every violation has been
     * offered to the baseline.
     */
    public function test_baseline_entries_that_matched_nothing_are_counted(): void
    {
        $rule = Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons');
        $before = ['src/Order.php' => "<?php\nnamespace App;\nclass Order {}\n"];
        $fixed = ['src/Order.php' => "<?php\nnamespace App;\nfinal class Order {}\n"];

        $known = Baseline::of(iterator_to_array($this->check($before, $rule)->ruleResults)[0]->violations);

        self::assertSame(0, $this->check($before, $rule, $known)->staleBaselineEntries);
        self::assertSame(1, $this->check($fixed, $rule, $known)->staleBaselineEntries);
    }

    public function test_no_baseline_means_nothing_is_stale(): void
    {
        $result = $this->check(
            ['src/Order.php' => "<?php\nnamespace App;\nclass Order {}\n"],
            Rule::allClasses()->should(new Constraint\IsFinal())->because('reasons')
        );

        self::assertSame(0, $result->staleBaselineEntries);
    }

    /** @param array<string, string> $files */
    private function check(array $files, Rule $rule, ?Baseline $baseline = null): CheckResult
    {
        $repository = new InMemoryFileRepository();

        foreach ($files as $path => $contents) {
            $repository = $repository->withFile($path, $contents);
        }

        $config = Config::create(__DIR__)->add([$rule])->withTargetPhpVersion('8.5');
        $storage = new InMemoryBaselineRepository();

        if (null !== $baseline) {
            $config = $config->withBaseline('known.json');
            $storage = new InMemoryBaselineRepository(['known.json' => $baseline]);
        }

        $index = InMemoryDependencyIndex::fromFiles($files);
        $parser = new RepositoryParser(new UpFrontFiles($repository, $config->dependencies(), $index));

        return (new Check($parser, $storage, $index, $repository))->run($config);
    }
}
