<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate;

use Arkitect\Evaluate\Constraint;
use Arkitect\Evaluate\ExtraArguments;
use Arkitect\Evaluate\Selector;
use PHPUnit\Framework\TestCase;

final class ExtraArgumentsTest extends TestCase
{
    /**
     * @dataProvider provideClassesThatTakeAList
     *
     * @param class-string $class
     * @param list<string> $list
     */
    public function test_a_second_list_is_rejected(string $class, array $list): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('takes only 1 argument');

        new $class($list, $list);
    }

    /** @return iterable<string, array{class-string, list<string>}> */
    public static function provideClassesThatTakeAList(): iterable
    {
        yield 'DependOnlyOnTheseNamespaces' => [Constraint\DependOnlyOnTheseNamespaces::class, ['App\Domain\\']];
        yield 'MatchOneOfTheseNames' => [Constraint\MatchOneOfTheseNames::class, ['*Controller']];
        yield 'NotDependOnTheseClasses' => [Constraint\NotDependOnTheseClasses::class, ['App\Order']];
        yield 'NotDependOnTheseFunctions' => [Constraint\NotDependOnTheseFunctions::class, ['dd']];
        yield 'NotDependOnTheseNamespaces' => [Constraint\NotDependOnTheseNamespaces::class, ['App\Infra\\']];
        yield 'NotResideInOneOfTheseNamespaces' => [Selector\NotResideInOneOfTheseNamespaces::class, ['App\Domain\\']];
        yield 'ResideInOneOfTheseDirectories' => [Selector\ResideInOneOfTheseDirectories::class, ['src/Domain']];
        yield 'ResideInOneOfTheseNamespaces' => [Selector\ResideInOneOfTheseNamespaces::class, ['App\Domain\\']];
    }

    public function test_the_message_quotes_the_extra_list_as_it_is_written_in_a_config(): void
    {
        $this->expectExceptionMessageMatches('/^'.preg_quote(
            "['App\Api\\\\', 'App\Cli\\\\']: NotDependOnTheseNamespaces takes only 1 argument, as in NotDependOnTheseNamespaces(['App\Admin\\\\']).",
            '/'
        ).'$/');

        new Constraint\NotDependOnTheseNamespaces(['App\Admin\\'], ['App\Api\\', 'App\Cli\\']); // @phpstan-ignore-line
    }

    public function test_every_extra_argument_is_quoted(): void
    {
        $this->expectExceptionMessage("'App\Api', true: ResideInOneOfTheseNamespaces takes only 1 argument");

        new Selector\ResideInOneOfTheseNamespaces(['App\Admin\\'], 'App\Api', true); // @phpstan-ignore-line
    }

    public function test_a_list_that_is_wrong_itself_is_never_suggested(): void
    {
        $this->expectExceptionMessage("'App\Admin': namespaces must end with a backslash");

        new Constraint\NotDependOnTheseNamespaces(['App\Admin'], ['App\Api']); // @phpstan-ignore-line
    }

    public function test_an_argument_the_constructor_declares_is_not_extra(): void
    {
        $this->expectNotToPerformAssertions();

        ExtraArguments::reject(Constraint\Extend::class, ['App\Base', Constraint\Depth::Direct]);
    }

    public function test_the_message_says_how_many_arguments_the_constructor_declares(): void
    {
        $this->expectExceptionMessage("true: Extend takes only 2 arguments, as in Extend('App\Base', ");

        ExtraArguments::reject(Constraint\Extend::class, ['App\Base', Constraint\Depth::Direct, true]);
    }
}
