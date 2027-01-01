<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate;

use Arkitect\Config;
use Arkitect\Evaluate\Constraint;
use Arkitect\Evaluate\ExtraArguments;
use Arkitect\Evaluate\Rule;
use Arkitect\Evaluate\Selector;
use PHPUnit\Framework\TestCase;

final class ExtraArgumentsTest extends TestCase
{
    /**
     * @dataProvider provideClassesThatTakeAList
     *
     * @param class-string $class
     * @param list<string> $example
     */
    public function test_a_second_list_is_rejected_with_an_example_that_works(string $class, array $example, string $spelled): void
    {
        new $class($example);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("takes only 1 argument, as in $spelled.");

        new $class($example, $example);
    }

    /** @return iterable<string, array{class-string, list<string>, string}> */
    public static function provideClassesThatTakeAList(): iterable
    {
        yield 'DependOnlyOnTheseNamespaces' => [Constraint\DependOnlyOnTheseNamespaces::class, ['App\Domain\\', 'App\Shared\\'], <<<'EXAMPLE'
            DependOnlyOnTheseNamespaces(['App\Domain\\', 'App\Shared\\'])
            EXAMPLE];
        yield 'MatchOneOfTheseNames' => [Constraint\MatchOneOfTheseNames::class, ['*Controller', '*Action'], <<<'EXAMPLE'
            MatchOneOfTheseNames(['*Controller', '*Action'])
            EXAMPLE];
        yield 'NotDependOnTheseClasses' => [Constraint\NotDependOnTheseClasses::class, ['App\Order', 'App\Invoice'], <<<'EXAMPLE'
            NotDependOnTheseClasses(['App\Order', 'App\Invoice'])
            EXAMPLE];
        yield 'NotDependOnTheseFunctions' => [Constraint\NotDependOnTheseFunctions::class, ['dd', 'dump'], <<<'EXAMPLE'
            NotDependOnTheseFunctions(['dd', 'dump'])
            EXAMPLE];
        yield 'NotDependOnTheseNamespaces' => [Constraint\NotDependOnTheseNamespaces::class, ['App\Domain\\', 'App\Infra\\'], <<<'EXAMPLE'
            NotDependOnTheseNamespaces(['App\Domain\\', 'App\Infra\\'])
            EXAMPLE];
        yield 'NotResideInOneOfTheseNamespaces' => [Selector\NotResideInOneOfTheseNamespaces::class, ['App\Domain\\', 'App\Application\\'], <<<'EXAMPLE'
            NotResideInOneOfTheseNamespaces(['App\Domain\\', 'App\Application\\'])
            EXAMPLE];
        yield 'ResideInOneOfTheseDirectories' => [Selector\ResideInOneOfTheseDirectories::class, ['src/Domain', 'src/Application'], <<<'EXAMPLE'
            ResideInOneOfTheseDirectories(['src/Domain', 'src/Application'])
            EXAMPLE];
        yield 'ResideInOneOfTheseNamespaces' => [Selector\ResideInOneOfTheseNamespaces::class, ['App\Domain\\', 'App\Application\\'], <<<'EXAMPLE'
            ResideInOneOfTheseNamespaces(['App\Domain\\', 'App\Application\\'])
            EXAMPLE];
    }

    /**
     * @dataProvider provideMethodsThatTakeAList
     *
     * @param list<string> $example
     */
    public function test_a_method_rejects_an_argument_after_its_list(object $object, string $method, array $example, string $message): void
    {
        $object->$method($example);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $object->$method($example, 'extra');
    }

    /** @return iterable<string, array{object, string, list<string>, string}> */
    public static function provideMethodsThatTakeAList(): iterable
    {
        yield 'except' => [Rule::allClasses(), 'except', ['App\Order', 'App\Invoice'], "'extra': except() takes only 1 argument, as in except(['App\Order', 'App\Invoice'])."];
        yield 'withDependencies' => [Config::create(__DIR__), 'withDependencies', ['vendor', 'tools'], "'extra': withDependencies() takes only 1 argument, as in withDependencies(['vendor', 'tools'])."];
        yield 'withoutScanning' => [Config::create(__DIR__), 'withoutScanning', ['var/cache', 'tests/fixtures'], "'extra': withoutScanning() takes only 1 argument, as in withoutScanning(['var/cache', 'tests/fixtures'])."];
    }

    public function test_the_message_quotes_the_extra_list_as_it_is_written_in_a_config(): void
    {
        $this->expectExceptionMessageMatches('/^'.preg_quote(
            "['App\Api\\\\', 'App\Cli\\\\']: NotDependOnTheseNamespaces takes only 1 argument, as in NotDependOnTheseNamespaces(['App\Domain\\\\', 'App\Infra\\\\']).",
            '/'
        ).'$/');

        new Constraint\NotDependOnTheseNamespaces(['App\Admin\\'], ['App\Api\\', 'App\Cli\\']); // @phpstan-ignore-line
    }

    public function test_every_extra_argument_is_quoted(): void
    {
        $this->expectExceptionMessage("'App\Api', true: ResideInOneOfTheseNamespaces takes only 1 argument");

        new Selector\ResideInOneOfTheseNamespaces(['App\Admin\\'], 'App\Api', true); // @phpstan-ignore-line
    }

    public function test_an_argument_the_constructor_declares_is_not_extra(): void
    {
        $this->expectNotToPerformAssertions();

        ExtraArguments::reject(Constraint\Extend::class, '__construct', ['App\Base', Constraint\Depth::Direct]);
    }

    public function test_the_message_says_how_many_arguments_the_constructor_declares(): void
    {
        $this->expectExceptionMessage("true: Extend takes only 2 arguments, as in Extend('App\Base').");

        ExtraArguments::reject(Constraint\Extend::class, '__construct', ['App\Base', Constraint\Depth::Direct, true], 'App\Base');
    }
}
