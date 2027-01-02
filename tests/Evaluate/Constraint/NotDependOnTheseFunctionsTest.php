<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Constraint;

use Arkitect\Evaluate\Constraint\NotDependOnTheseFunctions;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class NotDependOnTheseFunctionsTest extends TestCase
{
    public function test_a_call_to_a_named_function_is_a_violation_at_its_line(): void
    {
        self::assertSame(['7: depends on dd()'], $this->violations(['dd'], ['dd()' => 7, 'dump()' => 8]));
    }

    public function test_a_function_of_php_itself_can_be_named(): void
    {
        self::assertSame(['7: depends on var_dump()'], $this->violations(['var_dump'], ['var_dump()' => 7]));
    }

    public function test_a_pattern_names_the_functions_of_a_namespace(): void
    {
        self::assertSame(
            ['7: depends on App\Legacy\connect()'],
            $this->violations(['App\Legacy\*'], ['App\Legacy\connect()' => 7, 'App\connect()' => 8])
        );
    }

    public function test_a_class_with_the_name_of_a_named_function_is_not_that_function(): void
    {
        self::assertSame([], $this->violations(['App\Infra\Db'], ['App\Infra\Db' => 7]));
    }

    /**
     * @param list<string>       $functions
     * @param array<string, int> $dependencies
     *
     * @return list<string>
     */
    private function violations(array $functions, array $dependencies): array
    {
        $class = ParsedClassFixture::create('App\Domain\Order', dependencies: $dependencies);
        $violations = (new NotDependOnTheseFunctions($functions))->evaluate($class, ClassGraphFixture::create())->violations;

        return \array_map(static fn ($v) => $v->line.': '.$v->detail, array_values(iterator_to_array($violations)));
    }
}
