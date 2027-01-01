<?php

declare(strict_types=1);

namespace Arkitect\Tests\Cli;

use Arkitect\Cli\ComposerJson;
use Arkitect\Cli\StarterConfig;
use PHPUnit\Framework\TestCase;

final class StarterConfigTest extends TestCase
{
    public function test_it_writes_what_composer_json_says(): void
    {
        $config = $this->starterConfig(['App\\' => 'app/'], ['Tests\\' => 'tests/']);

        self::assertSame(<<<'PHP'
            <?php

            declare(strict_types=1);

            use Arkitect\Config;
            use Arkitect\Evaluate\Constraint;
            use Arkitect\Evaluate\Rule;
            use Arkitect\Evaluate\Selector;

            return Config::create(__DIR__)
                ->add([
                    Rule::allClasses()
                        ->that(new Selector\ResideInDirectory('app'))
                        ->should(new Constraint\NotDependOnTheseNamespaces(['Tests\\']))
                        ->because('the code we ship cannot need the tests to run'),
                ]);

            PHP, $config->toPhp());
        self::assertSame([], $config->listExamples());
    }

    public function test_it_covers_every_directory_and_every_namespace(): void
    {
        $config = $this->starterConfig(
            ['Acme\Core\\' => 'core/src', 'Acme\Http\\' => ['http/src', './http/lib/']],
            ['Acme\Core\Tests\\' => 'core/tests', 'Acme\Http\Tests\\' => 'http/tests']
        );

        self::assertStringContainsString(<<<'PHP'
                        ->that(new Selector\ResideInOneOfTheseDirectories([
                            'core/src',
                            'http/src',
                            'http/lib',
                        ]))
                        ->should(new Constraint\NotDependOnTheseNamespaces([
                            'Acme\Core\Tests\\',
                            'Acme\Http\Tests\\',
                        ]))
            PHP, $config->toPhp());
    }

    public function test_what_is_inside_another_is_not_repeated(): void
    {
        $config = $this->starterConfig(
            ['App\\' => 'src', 'App\Legacy\\' => 'src/Legacy', 'App\Again\\' => 'src/'],
            ['App\Tests\\' => 'tests', 'App\Tests\Fixtures\\' => 'fixtures']
        );

        self::assertStringContainsString("ResideInDirectory('src')", $config->toPhp());
        self::assertStringContainsString("NotDependOnTheseNamespaces(['App\\Tests\\\\'])", $config->toPhp());
    }

    public function test_a_path_is_written_without_the_steps_that_lead_nowhere(): void
    {
        $php = $this->starterConfig(['Acme\\' => './src//Lib/./Acme/'], ['T\\' => 'tests'])->toPhp();

        self::assertStringContainsString("ResideInDirectory('src/Lib/Acme')", $php);
    }

    public function test_a_directory_is_not_inside_one_whose_name_it_starts_with(): void
    {
        $php = $this->starterConfig(['A\\' => 'src', 'B\\' => 'src-legacy'], ['T\\' => 'tests'])->toPhp();

        self::assertStringContainsString("'src-legacy'", $php);
    }

    public function test_tests_inside_the_shipped_directory_are_left_out_of_the_rule(): void
    {
        $config = $this->starterConfig(['App\\' => 'src'], ['App\Tests\\' => 'src/Tests']);

        self::assertStringContainsString(
            "->that(new Selector\\ResideInDirectory('src'))\n"
            ."            ->andThat(new Selector\\NotResideInDirectory('src/Tests'))\n"
            .'            ->should(',
            $config->toPhp()
        );
    }

    public function test_a_namespace_that_shipped_code_is_in_too_is_not_forbidden(): void
    {
        $php = $this->starterConfig(['Acme\\' => 'src'], ['AcmeTest\\' => 'tests', 'Acme\\' => 'fixtures'])->toPhp();

        self::assertStringContainsString("NotDependOnTheseNamespaces(['AcmeTest\\\\'])", $php);
    }

    /**
     * @param array<string, mixed> $autoload
     * @param array<string, mixed> $autoloadDev
     *
     * @dataProvider provideWhatComposerJsonDoesNotSay
     */
    public function test_what_composer_json_does_not_say_is_an_example_to_correct(
        array $autoload,
        array $autoloadDev,
        string $directory,
        string $namespace,
        int $examples,
    ): void {
        $config = $this->starterConfig($autoload, $autoloadDev);

        self::assertStringContainsString("ResideInDirectory('$directory')", $config->toPhp());
        self::assertStringContainsString("NotDependOnTheseNamespaces(['$namespace\\\\'])", $config->toPhp());
        self::assertCount($examples, $config->listExamples());
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>, string, string, int}> */
    public static function provideWhatComposerJsonDoesNotSay(): iterable
    {
        yield 'nothing' => [[], [], 'src', 'App\Tests', 2];
        yield 'no autoload-dev' => [['Acme\\' => 'lib'], [], 'lib', 'App\Tests', 1];
        yield 'no autoload' => [[], ['Acme\Tests\\' => 'tests'], 'src', 'Acme\Tests', 1];
        yield 'code in the root' => [['Acme\\' => ''], ['Acme\Tests\\' => 'tests'], 'src', 'Acme\Tests', 1];
        yield 'code in the root, written ./' => [['Acme\\' => './'], ['Acme\Tests\\' => 'tests'], 'src', 'Acme\Tests', 1];
        yield 'code in the root and elsewhere' => [['A\\' => '.', 'B\\' => 'lib'], ['T\\' => 'tests'], 'src', 'T', 1];
        yield 'one namespace for code and tests' => [['Acme\\' => 'lib'], ['Acme\\' => 'tests'], 'lib', 'App\Tests', 1];
        yield 'tests without a namespace' => [['Acme\\' => 'lib'], ['' => 'tests'], 'lib', 'App\Tests', 1];
        yield 'code outside the project' => [['Acme\\' => '../lib'], ['T\\' => 'tests'], 'src', 'T', 1];
        yield 'values that are not paths' => [['Acme\\' => [1, null]], ['T\\' => 'tests'], 'src', 'T', 1];
    }

    /** @dataProvider provideJsonThatIsNotAComposerJson */
    public function test_a_composer_json_of_another_shape_says_nothing(string $json): void
    {
        self::assertCount(2, (new StarterConfig(new ComposerJson($json)))->listExamples());
    }

    /** @return iterable<array{string}> */
    public static function provideJsonThatIsNotAComposerJson(): iterable
    {
        yield ['null'];
        yield ['"autoload"'];
        yield ['{"autoload": "src", "autoload-dev": {"psr-4": "tests"}}'];
        yield ['[]'];
    }

    /**
     * @param array<string, mixed> $autoload
     * @param array<string, mixed> $autoloadDev
     */
    private function starterConfig(array $autoload, array $autoloadDev): StarterConfig
    {
        return new StarterConfig(new ComposerJson(json_encode([
            'autoload' => ['psr-4' => $autoload],
            'autoload-dev' => ['psr-4' => $autoloadDev],
        ], \JSON_THROW_ON_ERROR)));
    }
}
