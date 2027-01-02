<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Constraint;

use Arkitect\Evaluate\Constraint\Depth;
use Arkitect\Evaluate\Constraint\HaveTrait;
use Arkitect\Parser\ClassKind;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class HaveTraitTest extends TestCase
{
    public function test_a_trait_the_class_uses_satisfies_both_depths(): void
    {
        $class = ParsedClassFixture::create('App\Foo', traits: ['App\Loggable']);
        $graph = ClassGraphFixture::create($class);

        self::assertCount(0, (new HaveTrait('App\Loggable'))->evaluate($class, $graph)->violations);
        self::assertCount(0, (new HaveTrait('App\Loggable', Depth::Direct))->evaluate($class, $graph)->violations);
    }

    public function test_a_class_without_the_trait_is_a_violation(): void
    {
        $class = ParsedClassFixture::create('App\Foo', line: 12);

        $violations = iterator_to_array(
            (new HaveTrait('App\Loggable'))->evaluate($class, ClassGraphFixture::create($class))->violations
        );

        self::assertCount(1, $violations);
        self::assertSame('does not use the trait App\Loggable', $violations[0]->detail);
        self::assertSame(12, $violations[0]->line);
    }

    public function test_a_trait_used_by_the_parent_satisfies_only_the_transitive_check(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['App\Base']);
        $graph = ClassGraphFixture::create($class, ParsedClassFixture::create('App\Base', traits: ['App\Loggable']));

        self::assertCount(0, (new HaveTrait('App\Loggable'))->evaluate($class, $graph)->violations);

        $violations = (new HaveTrait('App\Loggable', Depth::Direct))->evaluate($class, $graph)->violations;

        self::assertCount(1, $violations);
        self::assertSame('does not directly use the trait App\Loggable', iterator_to_array($violations)[0]->detail);
    }

    public function test_the_trait_itself_is_let_through(): void
    {
        $trait = ParsedClassFixture::create('App\Loggable', kind: ClassKind::Trait);

        $outcome = (new HaveTrait('App\Loggable'))->evaluate($trait, ClassGraphFixture::create($trait));

        self::assertCount(0, $outcome->violations);
    }

    public function test_direct_depth_does_not_let_the_trait_itself_through(): void
    {
        $trait = ParsedClassFixture::create('App\Loggable', kind: ClassKind::Trait);

        $outcome = (new HaveTrait('App\Loggable', Depth::Direct))->evaluate($trait, ClassGraphFixture::create($trait));

        self::assertCount(1, $outcome->violations);
    }

    public function test_an_unparsed_parent_goes_to_the_unresolved_channel(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['Vendor\NeverParsed']);

        $outcome = (new HaveTrait('App\Loggable'))->evaluate($class, ClassGraphFixture::create($class));

        self::assertCount(0, $outcome->violations);
        self::assertCount(1, $outcome->unresolved);
        self::assertSame(
            'cannot be checked against App\Loggable',
            iterator_to_array($outcome->unresolved)[0]->detail
        );
    }

    /** @dataProvider provideDepths */
    public function test_it_does_not_apply_to_an_interface(Depth $depth): void
    {
        $interface = ParsedClassFixture::create('App\Repo', kind: ClassKind::Interface);

        $outcome = (new HaveTrait('App\Loggable', $depth))->evaluate($interface, ClassGraphFixture::create($interface));

        self::assertCount(0, $outcome->violations);
        self::assertCount(1, $outcome->notApplicable);
        self::assertSame(
            'an interface cannot use a trait',
            iterator_to_array($outcome->notApplicable)[0]->detail
        );
    }

    /** @return iterable<string, array{Depth}> */
    public static function provideDepths(): iterable
    {
        yield 'transitive' => [Depth::Transitive];
        yield 'direct' => [Depth::Direct];
    }

    public function test_an_enum_is_judged(): void
    {
        $enum = ParsedClassFixture::create('App\Status', kind: ClassKind::Enum);

        $outcome = (new HaveTrait('App\Loggable'))->evaluate($enum, ClassGraphFixture::create($enum));

        self::assertCount(1, $outcome->violations);
    }

    public function test_a_leading_separator_names_the_same_trait(): void
    {
        $class = ParsedClassFixture::create('App\Foo', traits: ['App\Loggable']);

        $outcome = (new HaveTrait('\App\Loggable'))->evaluate($class, ClassGraphFixture::create($class));

        self::assertCount(0, $outcome->violations);
    }
}
