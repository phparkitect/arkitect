<?php

declare(strict_types=1);

namespace Arkitect\Tests\Cli;

use Arkitect\Cli\Console;
use Arkitect\Config;
use PHPUnit\Framework\TestCase;

/**
 * Exercised against a real directory and a real config file, the way
 * FilesystemFileRepositoryTest is: an adapter that is only ever tested
 * through a double is an adapter nobody checked.
 */
final class ConsoleTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/arkitect-cli-'.bin2hex(random_bytes(6));

        mkdir($this->root.'/src', 0o777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root.'/{,.}*', \GLOB_BRACE) ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach (glob($this->root.'/src/*') ?: [] as $path) {
            unlink($path);
        }

        rmdir($this->root.'/src');
        rmdir($this->root);
    }

    public function test_a_codebase_that_satisfies_its_rules_exits_clean(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('arch.php', $this->config());

        [$code, $out] = $this->arkitect('check');

        self::assertSame(0, $code);
        self::assertStringContainsString('no violations', $out);
    }

    public function test_a_violation_exits_one_and_says_where(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nclass Order {}\n");
        $this->write('arch.php', $this->config());

        [$code, $out] = $this->arkitect('check');

        self::assertSame(1, $code);
        self::assertStringContainsString('src/Order.php:3', $out);
    }

    /** Checking is what it does when nothing else is asked. */
    public function test_a_file_that_cannot_be_parsed_exits_one_without_a_verdict(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('src/Broken.php', '<?php class {{{ broken');
        $this->write('arch.php', $this->config());

        [$code, $out] = $this->arkitect('check');

        self::assertSame(1, $code);
        self::assertStringContainsString('could not parse 1 file, so no rule was checked', $out);
        self::assertStringNotContainsString('no violations', $out);
    }

    public function test_a_rule_that_matches_no_class_exits_one(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('arch.php', str_replace(
            '->should(',
            "->that(new \\Arkitect\\Evaluate\\Selector\\ResideInNamespace('App\\Nope\\\\'))->should(",
            $this->config()
        ));

        [$code, $out] = $this->arkitect('check');

        self::assertSame(1, $code);
        self::assertStringContainsString('"everything is final" matched no classes', $out);
        self::assertStringNotContainsString('✓', $out);
    }

    public function test_a_rule_that_can_apply_to_no_class_exits_one(): void
    {
        $this->write('src/Repo.php', "<?php\nnamespace App;\ninterface Repo {}\n");
        $this->write('arch.php', $this->config());

        [$code, $out] = $this->arkitect('check');

        self::assertSame(1, $code);
        self::assertStringNotContainsString('✓', $out);
    }

    public function test_a_rule_that_can_apply_to_some_classes_exits_clean(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('src/Repo.php', "<?php\nnamespace App;\ninterface Repo {}\n");
        $this->write('arch.php', $this->config());

        [$code, $out] = $this->arkitect('check');

        self::assertSame(0, $code);
        self::assertStringContainsString('src/Repo.php:3  an interface cannot be final', $out);
    }

    public function test_a_config_without_rules_exits_one(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('arch.php', \sprintf("<?php\n\nreturn \\Arkitect\\Config::create('%s');\n", $this->root));

        [$code, $out] = $this->arkitect('check');

        self::assertSame(1, $code);
        self::assertStringContainsString('the config has no rules', $out);
        self::assertStringNotContainsString('✓', $out);
    }

    public function test_a_file_that_cannot_be_parsed_stops_nothing_when_its_directory_is_not_scanned(): void
    {
        $this->write('Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('src/Broken.php', '<?php class {{{ broken');
        $this->write('arch.php', str_replace('->add(', "->withoutScanning(['src'])->add(", $this->config()));

        [$code, $out] = $this->arkitect('check');

        self::assertSame(0, $code);
        self::assertStringContainsString('1 class,', $out);
    }

    public function test_a_class_declared_twice_exits_one_without_a_verdict(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('src/OrderCopy.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('arch.php', $this->config());

        [$code, $out] = $this->arkitect('check');

        self::assertSame(1, $code);
        self::assertStringContainsString('1 class declared more than once, so no rule was checked', $out);
        self::assertStringNotContainsString('no violations', $out);
    }

    public function test_the_command_can_be_left_out(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nclass Order {}\n");
        $this->write('arch.php', $this->config());

        self::assertSame(1, $this->arkitect()[0]);
    }

    public function test_generating_then_checking_goes_clean_and_skipping_shows_it_again(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nclass Order {}\n");
        $this->write('arch.php', $this->config(baseline: 'baseline.json'));

        [$code, $out] = $this->arkitect('generate-baseline');
        self::assertSame(0, $code);
        self::assertStringContainsString('accepted 1', $out);

        self::assertSame(0, $this->arkitect('check')[0]);
        self::assertSame(1, $this->arkitect('check', '--skip-baseline')[0]);
    }

    public function test_a_second_command_is_a_usage_error_and_runs_neither(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nclass Order {}\n");
        $this->write('arch.php', $this->config());

        [$code, $out, $err] = $this->arkitect('check', 'generate-baseline');

        self::assertSame(2, $code);
        self::assertSame('', $out);
        self::assertStringContainsString('"check" and "generate-baseline"', $err);
        self::assertFileDoesNotExist($this->root.'/'.Config::DEFAULT_BASELINE);
    }

    public function test_a_missing_config_is_a_usage_error_not_a_crash(): void
    {
        [$code, , $err] = $this->arkitect('check');

        self::assertSame(2, $code);
        self::assertStringContainsString('No config at', $err);
    }

    public function test_a_config_that_returns_the_wrong_thing_says_what_it_returned(): void
    {
        $this->write('arch.php', "<?php\n\nreturn ['not', 'a', 'config'];\n");

        [$code, , $err] = $this->arkitect('check');

        self::assertSame(2, $code);
        self::assertStringContainsString('has to return a Config', $err);
    }

    public function test_a_value_the_config_may_not_hold_is_reported_with_its_line(): void
    {
        $this->write('arch.php', "<?php\n\nnew \\Arkitect\\Evaluate\\Selector\\ResideInNamespace('App');\n");

        [$code, $out, $err] = $this->arkitect();

        self::assertSame(2, $code);
        self::assertSame('', $out);
        self::assertSame($this->root."/arch.php:3: 'App': namespaces must end with a backslash, as in 'App\\\\'.\n", $err);
    }

    public function test_a_mistake_in_a_file_the_config_requires_is_reported_with_both_lines(): void
    {
        $this->write('rules.php', "<?php\n\nreturn fn (string \$namespace) => new \\Arkitect\\Evaluate\\Selector\\ResideInNamespace(\$namespace);\n");
        $this->write('arch.php', "<?php\n\n\$in = require __DIR__.'/rules.php';\n\n\$in('App');\n");

        [$code, , $err] = $this->arkitect();

        self::assertSame(2, $code);
        self::assertStringStartsWith($this->root."/rules.php:3: 'App': ", $err);
        self::assertStringEndsWith("\n  called from ".$this->root."/arch.php:5\n", $err);
    }

    /** @dataProvider provideListsWrittenAsStrings */
    public function test_a_list_written_as_a_string_is_reported_with_its_line(string $statement, string $message): void
    {
        $this->write('arch.php', "<?php\n\n$statement\n");

        [$code, , $err] = $this->arkitect();

        self::assertSame(2, $code);
        self::assertSame($this->root."/arch.php:3: $message must be of type array, string given\n", $err);
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideListsWrittenAsStrings(): iterable
    {
        yield 'namespaces' => ["new Arkitect\Evaluate\Selector\ResideInOneOfTheseNamespaces('App');", 'Arkitect\Evaluate\Selector\ResideInOneOfTheseNamespaces::__construct(): Argument #1 ($namespaces)'];
        yield 'dependencies' => ["Arkitect\Config::create(__DIR__)->withDependencies('vendor', 'tools');", 'Arkitect\Config::withDependencies(): Argument #1 ($directories)'];
        yield 'directories not to scan' => ["Arkitect\Config::create(__DIR__)->withoutScanning('fixtures');", 'Arkitect\Config::withoutScanning(): Argument #1 ($directories)'];
        yield 'excluded classes' => ["Arkitect\Evaluate\Rule::allClasses()->except('App\Order', 'App\Invoice');", 'Arkitect\Evaluate\AllClasses::except(): Argument #1 ($classes)'];
    }

    public function test_a_rule_without_its_reason_is_reported_with_its_position(): void
    {
        $this->write('arch.php', <<<'PHP'
            <?php

            use Arkitect\Config;
            use Arkitect\Evaluate\Constraint\IsFinal;
            use Arkitect\Evaluate\Rule;

            return Config::create(__DIR__)->add([Rule::allClasses()->should(new IsFinal())->because('a'), Rule::allClasses()->should(new IsFinal())]);
            PHP);

        [$code, $out, $err] = $this->arkitect();

        self::assertSame(2, $code);
        self::assertSame('', $out);
        self::assertSame($this->root."/arch.php:7: rule 2 must end with its reason, as in ->because('...')\n", $err);
    }

    public function test_an_arkitect_class_that_does_not_exist_is_reported_with_its_line(): void
    {
        $this->write('arch.php', "<?php\n\n\\Arkitect\\ClassSet::fromDir(__DIR__);\n");

        [$code, , $err] = $this->arkitect();

        self::assertSame(2, $code);
        self::assertSame($this->root."/arch.php:3: Class \"Arkitect\\ClassSet\" not found\n", $err);
    }

    /**
     * Only what is certainly a mistake in the config loses its stack trace:
     * anything else could be a bug, of arkitect or of the code it loads.
     *
     * @dataProvider provideErrorsThatAreNotMistakesInTheConfig
     */
    public function test_any_other_error_keeps_its_stack_trace(string $statement, string $error): void
    {
        $this->write('arch.php', "<?php\n\n$statement\n");

        $this->expectException($error);

        $this->arkitect();
    }

    /** @return iterable<string, array{string, class-string<\Throwable>}> */
    public static function provideErrorsThatAreNotMistakesInTheConfig(): iterable
    {
        yield 'a runtime exception of the project' => ["throw new RuntimeException('no');", \RuntimeException::class];
        yield 'an invalid argument exception of the project' => ["throw new InvalidArgumentException('no');", \InvalidArgumentException::class];
        yield 'a class of the project that does not exist' => ['new App\Missing();', \Error::class];
        yield 'a wrong type further inside arkitect' => ['new Arkitect\Evaluate\Selector\ResideInOneOfTheseNamespaces([[]]);', \TypeError::class];
        yield 'a wrong type in a function of the project' => ['(function (int $n) {})([]);', \TypeError::class];
    }

    public function test_help_asks_for_nothing_and_exits_clean(): void
    {
        [$code, $out] = $this->arkitect('--help');

        self::assertSame(0, $code);
        self::assertStringContainsString('generate-baseline', $out);
    }

    public function test_the_version_asks_for_nothing_and_exits_clean(): void
    {
        [$code, $out] = $this->arkitect('--version');

        self::assertSame(0, $code);
        self::assertSame("PHPArkitect, run from its own source: only an installed one has a version\n", $out);
    }

    public function test_the_gitlab_format_prints_a_code_quality_array(): void
    {
        $this->write('arch.php', $this->config());
        $this->write('Order.php', "<?php\nnamespace App;\nclass Order {}\n");

        [$code, $out] = $this->arkitect('--format=gitlab');

        self::assertSame(1, $code);

        $entries = json_decode($out, true, flags: \JSON_THROW_ON_ERROR);

        self::assertCount(1, $entries);
        self::assertSame('Order.php', $entries[0]['location']['path']);
    }

    public function test_the_gitlab_format_points_at_the_config_from_the_root(): void
    {
        $this->write('arch.php', \sprintf("<?php\n\nreturn \\Arkitect\\Config::create('%s');\n", $this->root));

        [$code, $out] = $this->arkitect('--format=gitlab');

        self::assertSame(1, $code);
        self::assertSame('arch.php', json_decode($out, true, flags: \JSON_THROW_ON_ERROR)[0]['location']['path']);
    }

    /**
     * A format nobody implements is a misuse, not an empty report: the run
     * would otherwise exit as if it had said something.
     */
    public function test_an_unknown_format_is_refused(): void
    {
        $this->write('arch.php', $this->config());

        [$code, , $err] = $this->arkitect('--format=json');

        self::assertSame(2, $code);
        self::assertStringContainsString('Unknown format "json"', $err);
    }

    public function test_the_help_lists_the_formats(): void
    {
        [, $out] = $this->arkitect('--help');

        self::assertStringContainsString('--format', $out);
        self::assertStringContainsString('gitlab', $out);
    }

    /**
     * The adoption path, end to end and with nothing in the config: accept
     * what is there, then pass.
     */
    public function test_a_generated_baseline_is_picked_up_without_being_declared(): void
    {
        $this->write('arch.php', $this->config());
        $this->write('Order.php', "<?php\nnamespace App;\nclass Order {}\n");

        [$code, $out] = $this->arkitect('generate-baseline');

        self::assertSame(0, $code);
        self::assertSame("accepted 1 violation\n", $out);
        self::assertFileExists($this->root.'/'.Config::DEFAULT_BASELINE);

        [$code] = $this->arkitect();

        self::assertSame(0, $code);
    }

    public function test_the_baseline_commands_count_in_the_singular_and_in_the_plural(): void
    {
        $this->write('arch.php', $this->config());
        $this->write('Order.php', "<?php\nnamespace App;\nclass Order {}\n");
        $this->write('Invoice.php', "<?php\nnamespace App;\nclass Invoice {}\n");

        self::assertSame("accepted 2 violations\n", $this->arkitect('generate-baseline')[1]);

        $this->write('Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");

        self::assertSame("dropped 1 entry that no longer matched\n", $this->arkitect('prune-baseline')[1]);
        self::assertSame("dropped 0 entries that no longer matched\n", $this->arkitect('prune-baseline')[1]);
    }

    public function test_skip_baseline_ignores_the_one_it_found(): void
    {
        $this->write('arch.php', $this->config());
        $this->write('Order.php', "<?php\nnamespace App;\nclass Order {}\n");

        $this->arkitect('generate-baseline');

        [$code, $out] = $this->arkitect('--skip-baseline');

        self::assertSame(1, $code);
        self::assertStringContainsString('is not final', $out);
    }

    /**
     * The suggested command is the one that was just run, so it can be
     * copied out of the output. A hardcoded name would be wrong for a
     * composer install, a phar, or a global bin.
     */
    public function test_the_suggested_command_is_the_one_that_was_invoked(): void
    {
        $this->write('arch.php', $this->config());
        $this->write('Order.php', "<?php\nnamespace App;\nclass Order {}\n");

        $this->arkitect('generate-baseline');
        $this->write('Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");

        [, $out] = $this->arkitect();

        // the helper always passes --config, so the suggestion has to carry it
        self::assertStringContainsString('run `bin/arkitect --config='.$this->root.'/arch.php prune-baseline`', $out);
    }

    /**
     * @dataProvider provideUnreadableBaselines
     */
    public function test_a_baseline_it_cannot_read_is_a_usage_error(string $contents, string $problem): void
    {
        foreach ([null, 'accepted.json'] as $declared) {
            $this->write('arch.php', $this->config($declared));
            $name = $declared ?? Config::DEFAULT_BASELINE;
            $this->write($name, $contents);

            $this->assertBaselineIsRefused($name.$problem."\n");
            self::assertStringEqualsFile($this->root.'/'.$name, $contents);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideUnreadableBaselines(): iterable
    {
        yield 'a git conflict' => ["<<<<<<< HEAD\n[]\n=======\n[]\n>>>>>>> main\n", ' is not valid JSON: Syntax error.'];
        yield 'another JSON file' => ['{"name": "acme/shop"}', ' is not a baseline.'];
    }

    public function test_a_baseline_of_1x_is_refused_with_the_command_that_replaces_it(): void
    {
        $this->write('Order.php', "<?php\nnamespace App;\nclass Order {}\n");

        foreach ([null, 'accepted.json'] as $declared) {
            $this->write('arch.php', $this->config($declared));
            $name = $declared ?? Config::DEFAULT_BASELINE;
            $this->write($name, '{"violations": [{"fqcn": "App\\\\Order", "line": 3, "error": "should be final"}], "stopOnFailure": false}');

            $this->assertBaselineIsRefused(
                $name." was generated by arkitect 1.x, and 2.0 cannot read it.\n"
                .'Replace it with: bin/arkitect --config='.$this->root."/arch.php generate-baseline\n"
            );

            self::assertSame(0, $this->arkitect('generate-baseline')[0]);
            self::assertSame(0, $this->arkitect('check')[0]);
        }
    }

    public function test_the_executable_is_not_stopped_by_the_memory_limit_of_php(): void
    {
        $this->write('src/Order.php', "<?php\nnamespace App;\nfinal class Order {}\n");
        $this->write('arch.php', str_replace('return ', "str_repeat('x', 64 * 1024 * 1024);\n\nreturn ", $this->config()));

        exec(\sprintf(
            '%s -d memory_limit=32M %s --config=%s 2>&1',
            escapeshellarg(\PHP_BINARY),
            escapeshellarg(__DIR__.'/../../bin/arkitect'),
            escapeshellarg($this->root.'/arch.php')
        ), $output, $code);

        self::assertSame(0, $code, implode("\n", $output));
    }

    private function assertBaselineIsRefused(string $message): void
    {
        foreach (['check', 'prune-baseline'] as $command) {
            self::assertSame([2, '', $message], $this->arkitect($command), $command);
        }
    }

    /** @return array{int, string, string} */
    private function arkitect(string ...$arguments): array
    {
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');

        $code = (new Console())->run(
            ['bin/arkitect', ...$arguments, '--config='.$this->root.'/arch.php'],
            $out,
            $err
        );

        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }

    private function write(string $path, string $contents): void
    {
        file_put_contents($this->root.'/'.$path, $contents);
    }

    private function config(?string $baseline = null): string
    {
        return \sprintf(
            "<?php\n\nreturn \\Arkitect\\Config::create('%s')%s->add([\n"
            ."    \\Arkitect\\Evaluate\\Rule::allClasses()\n"
            ."        ->should(new \\Arkitect\\Evaluate\\Constraint\\IsFinal())\n"
            ."        ->because('everything is final'),\n"
            ."]);\n",
            $this->root,
            null === $baseline ? '' : \sprintf("->withBaseline('%s')", $baseline)
        );
    }
}
