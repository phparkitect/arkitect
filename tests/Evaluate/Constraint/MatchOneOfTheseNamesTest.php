<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Constraint;

use Arkitect\Evaluate\Constraint\MatchOneOfTheseNames;
use Arkitect\Evaluate\Violation;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class MatchOneOfTheseNamesTest extends TestCase
{
    public function test_a_name_matching_any_of_the_patterns_produces_no_violations(): void
    {
        self::assertCount(0, $this->violations(['*Controller', '*Action'], 'App\Http\UserController'));
        self::assertCount(0, $this->violations(['*Controller', '*Action'], 'App\Http\ShowUserAction'));
    }

    public function test_a_name_matching_none_of_the_patterns_produces_one_violation(): void
    {
        $violations = $this->violations(['*Controller', '*Action'], 'App\Http\UserRepository');

        self::assertCount(1, $violations);
        self::assertSame(MatchOneOfTheseNames::class, $violations[0]->constraint);
        self::assertSame('does not have a name matching *Controller or *Action', $violations[0]->detail);
    }

    public function test_the_namespace_is_not_part_of_what_the_patterns_see(): void
    {
        self::assertCount(1, $this->violations(['*Controller', '*Action'], 'App\ControllerSupport\Order'));
    }

    public function test_an_empty_list_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("MatchOneOfTheseNames([]): give at least one pattern, as in ['*Controller', '*Action'].");

        new MatchOneOfTheseNames([]);
    }

    public function test_the_order_of_the_patterns_does_not_change_the_identity_of_a_violation(): void
    {
        $violation = $this->violations(['*Controller', '*Action'], 'App\Order')[0];
        $reordered = $this->violations(['*Action', '*Controller'], 'App\Order')[0];
        $other = $this->violations(['*Controller', '*Command'], 'App\Order')[0];

        self::assertSame($violation->identity(), $reordered->identity());
        self::assertNotSame($violation->identity(), $other->identity());
    }

    /**
     * @param list<string> $patterns
     *
     * @return list<Violation>
     */
    private function violations(array $patterns, string $fqcn): array
    {
        $outcome = (new MatchOneOfTheseNames($patterns))->evaluate(ParsedClassFixture::create($fqcn), ClassGraphFixture::create());

        return iterator_to_array($outcome->violations, false);
    }
}
