<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate;

use Arkitect\Evaluate\NamePattern;
use PHPUnit\Framework\TestCase;

final class NamePatternTest extends TestCase
{
    public function test_a_pattern_without_wildcards_matches_the_exact_name(): void
    {
        self::assertTrue((new NamePattern('App\Domain\Order'))->matches('App\Domain\Order'));
    }

    public function test_matching_a_name_does_not_reach_beneath_it(): void
    {
        self::assertFalse((new NamePattern('App\Domain'))->matches('App\Domain\Order'));
    }

    public function test_a_star_stays_inside_one_segment(): void
    {
        $pattern = new NamePattern('App\*\Order');

        self::assertTrue($pattern->matches('App\Domain\Order'));
        self::assertFalse($pattern->matches('App\Domain\Nested\Order'));
    }

    public function test_a_double_star_stands_for_any_number_of_segments_including_none(): void
    {
        $pattern = new NamePattern('App\**\Order');

        self::assertTrue($pattern->matches('App\Order'));
        self::assertTrue($pattern->matches('App\Domain\Order'));
        self::assertTrue($pattern->matches('App\Domain\Nested\Order'));
    }

    public function test_a_star_can_stand_for_part_of_a_segment(): void
    {
        $pattern = new NamePattern('Arkitect\Evaluate\Violation*');

        self::assertTrue($pattern->matches('Arkitect\Evaluate\Violation'));
        self::assertTrue($pattern->matches('Arkitect\Evaluate\Violations'));
        self::assertFalse($pattern->matches('Arkitect\Evaluate\Violation\Thing'));
    }

    public function test_a_name_suffix_anywhere_takes_a_double_star(): void
    {
        self::assertFalse((new NamePattern('*Controller'))->matches('App\Http\UserController'));
        self::assertTrue((new NamePattern('**\*Controller'))->matches('App\Http\UserController'));
    }

    /**
     * A pattern nothing can ever match is a config mistake, not a rule that
     * silently passes.
     */
    public function test_an_empty_pattern_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new NamePattern('');
    }

    public function test_a_regex_is_rejected_as_a_pattern(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new NamePattern('/^App\\\\.*/');
    }

    public function test_a_question_mark_is_not_a_wildcard(): void
    {
        $this->expectExceptionMessage("'App\V?\Thing': names are written with letters, digits, _ \\ and the wildcards * and **, as in App\*\Domain.");

        new NamePattern('App\V?\Thing');
    }

    public function test_a_double_star_inside_a_segment_is_rejected(): void
    {
        $this->expectExceptionMessage("'App\Foo**': ** stands for whole segments, as in App\**\Domain.");

        new NamePattern('App\Foo**');
    }

    public function test_a_namespace_is_rejected(): void
    {
        $this->expectExceptionMessage("'App\Domain\\' is a namespace: a class or function is expected here.");

        new NamePattern('App\Domain\\');
    }

    public function test_the_rejection_shows_what_was_given_not_what_was_normalized(): void
    {
        $this->expectExceptionMessage("'\App\Domain[0-9]': ");

        new NamePattern('\App\Domain[0-9]');
    }
}
