<?php

declare(strict_types=1);

namespace Arkitect\Tests\Resolve;

use Arkitect\Parser\ClassKind;
use Arkitect\Parser\Dependencies;
use Arkitect\Parser\ParsedClass;
use Arkitect\Parser\RepositoryParser;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Parser\TypeReference;
use Arkitect\Parser\TypeReferences;
use Arkitect\Resolve\Membership;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\FileSystem\InMemoryFileRepository;
use PHPUnit\Framework\TestCase;

final class ClassGraphTest extends TestCase
{
    public function test_a_class_is_a_itself_even_if_never_parsed(): void
    {
        $classGraph = ClassGraphFixture::create();

        self::assertSame(Membership::Yes, $classGraph->isA('App\Foo', 'App\Foo'));
    }

    public function test_direct_extends_is_a_match(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Child', extends: ['App\Parent_']));

        self::assertSame(Membership::Yes, $classGraph->isA('App\Child', 'App\Parent_'));
    }

    public function test_transitive_extends_is_a_match(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\A', extends: ['App\B']),
            $this->classOf('App\B', extends: ['App\C']),
        );

        self::assertSame(Membership::Yes, $classGraph->isA('App\A', 'App\C'));
    }

    public function test_direct_implements_is_a_match(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Impl', implements: ['App\Iface']));

        self::assertSame(Membership::Yes, $classGraph->isA('App\Impl', 'App\Iface'));
    }

    public function test_interface_extending_interface_is_transitive(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Impl', implements: ['App\B']),
            $this->classOf('App\B', extends: ['App\A']),
        );

        self::assertSame(Membership::Yes, $classGraph->isA('App\Impl', 'App\A'));
    }

    public function test_a_class_is_a_the_interfaces_its_parent_implements(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Child', extends: ['App\Parent_']),
            $this->classOf('App\Parent_', implements: ['App\Iface']),
        );

        self::assertSame(Membership::Yes, $classGraph->isA('App\Child', 'App\Iface'));
    }

    public function test_unrelated_classes_are_not_a_match(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\A', extends: ['App\B']),
            $this->classOf('App\B'),
        );

        self::assertSame(Membership::No, $classGraph->isA('App\A', 'App\Unrelated'));
    }

    public function test_an_ancestor_outside_the_parsed_set_is_unknown_not_false(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Child', extends: ['Vendor\Unparsed']));

        self::assertSame(Membership::Unknown, $classGraph->isA('App\Child', 'App\Something'));
    }

    public function test_a_confirmed_match_on_one_branch_wins_over_an_unknown_branch(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Child', extends: ['Vendor\Unparsed'], implements: ['App\Iface']),
        );

        self::assertSame(Membership::Yes, $classGraph->isA('App\Child', 'App\Iface'));
    }

    public function test_using_a_trait_does_not_make_it_a_match(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo', traits: ['App\Loggable']));

        self::assertSame(Membership::No, $classGraph->isA('App\Foo', 'App\Loggable'));
    }

    public function test_a_class_never_seen_anywhere_is_unknown(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo'));

        self::assertSame(Membership::Unknown, $classGraph->isA('Totally\Unseen', 'App\Foo'));
    }

    public function test_a_declared_parent_is_an_ancestor(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Child', extends: ['App\Base']));

        self::assertSame(Membership::Yes, $classGraph->hasAncestor('App\Child', 'App\Base'));
    }

    public function test_a_grandparent_is_an_ancestor(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Child', extends: ['App\Middle']),
            $this->classOf('App\Middle', extends: ['App\Base']),
        );

        self::assertSame(Membership::Yes, $classGraph->hasAncestor('App\Child', 'App\Base'));
    }

    public function test_an_interface_extending_an_interface_is_an_ancestor(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\B', extends: ['App\A']));

        self::assertSame(Membership::Yes, $classGraph->hasAncestor('App\B', 'App\A'));
    }

    /**
     * The difference from isA(): an implemented interface is a supertype but
     * not an ancestor, so Extend and IsA can't be the same question.
     */
    public function test_an_implemented_interface_is_not_an_ancestor(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Service', implements: ['App\Iface']));

        self::assertSame(Membership::No, $classGraph->hasAncestor('App\Service', 'App\Iface'));
    }

    /**
     * The other difference from isA(), which is reflexive: a class is a
     * subtype of itself, but it is not its own ancestor.
     */
    public function test_a_class_is_not_its_own_ancestor(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo'));

        self::assertSame(Membership::No, $classGraph->hasAncestor('App\Foo', 'App\Foo'));
    }

    public function test_a_class_declaring_no_parent_has_no_ancestor(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo'));

        self::assertSame(Membership::No, $classGraph->hasAncestor('App\Foo', 'App\Base'));
    }

    /**
     * The name matches before the walk continues into the parent, so a
     * vendor parent nobody parsed still answers definitively.
     */
    public function test_a_declared_parent_outside_the_parsed_set_still_matches(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Child', extends: ['Vendor\Unparsed']));

        self::assertSame(Membership::Yes, $classGraph->hasAncestor('App\Child', 'Vendor\Unparsed'));
    }

    public function test_an_unparsed_parent_makes_a_different_target_unknown(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Child', extends: ['Vendor\Unparsed']));

        self::assertSame(Membership::Unknown, $classGraph->hasAncestor('App\Child', 'App\Base'));
    }

    public function test_a_class_never_seen_has_an_unknown_ancestry(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo'));

        self::assertSame(Membership::Unknown, $classGraph->hasAncestor('Totally\Unseen', 'App\Base'));
    }

    public function test_a_name_declared_twice_has_the_parents_of_both_declarations(): void
    {
        $modern = $this->classOf('Acme\Token', extends: ['PhpToken'], implements: ['Acme\Modern']);
        $legacy = $this->classOf('Acme\Token', extends: ['Acme\Base'], implements: ['Acme\Legacy']);

        foreach ([[$modern, $legacy], [$legacy, $modern]] as $declarations) {
            $classGraph = ClassGraphFixture::create(...$declarations);

            self::assertSame(Membership::Yes, $classGraph->hasAncestor('Acme\Token', 'PhpToken'));
            self::assertSame(Membership::Yes, $classGraph->hasAncestor('Acme\Token', 'Acme\Base'));
            self::assertSame(Membership::Yes, $classGraph->isA('Acme\Token', 'Acme\Modern'));
            self::assertSame(Membership::Yes, $classGraph->isA('Acme\Token', 'Acme\Legacy'));
        }
    }

    public function test_an_interface_reached_by_two_paths_is_a_match(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Impl', implements: ['App\Left', 'App\Right']),
            $this->classOf('App\Left', extends: ['App\Top']),
            $this->classOf('App\Right', extends: ['App\Top']),
            $this->classOf('App\Top'),
        );

        self::assertSame(Membership::Yes, $classGraph->isA('App\Impl', 'App\Top'));
        self::assertSame(Membership::No, $classGraph->isA('App\Impl', 'App\Unrelated'));
    }

    /** @dataProvider provideBothOrders */
    public function test_a_match_further_up_one_path_wins_over_an_unknown_on_the_other(string ...$paths): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Bottom', extends: $paths),
            $this->classOf('App\Followed', extends: ['App\Top']),
            $this->classOf('App\CutShort', extends: ['Vendor\Unparsed']),
            $this->classOf('App\Top'),
        );

        self::assertSame(Membership::Yes, $classGraph->isA('App\Bottom', 'App\Top'));
        self::assertSame(Membership::Yes, $classGraph->hasAncestor('App\Bottom', 'App\Top'));
    }

    /** @dataProvider provideBothOrders */
    public function test_an_unknown_on_one_path_is_not_hidden_by_a_no_on_the_other(string ...$paths): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Bottom', extends: $paths),
            $this->classOf('App\Followed', extends: ['App\Top']),
            $this->classOf('App\CutShort', extends: ['Vendor\Unparsed']),
            $this->classOf('App\Top'),
        );

        self::assertSame(Membership::Unknown, $classGraph->isA('App\Bottom', 'App\Unrelated'));
        self::assertSame(Membership::Unknown, $classGraph->hasAncestor('App\Bottom', 'App\Unrelated'));
    }

    public static function provideBothOrders(): iterable
    {
        yield 'unknown path last' => ['App\Followed', 'App\CutShort'];
        yield 'unknown path first' => ['App\CutShort', 'App\Followed'];
    }

    public function test_two_paths_meeting_at_an_unparsed_parent_are_unknown(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Bottom', extends: ['App\Left', 'App\Right']),
            $this->classOf('App\Left', extends: ['Vendor\Unparsed']),
            $this->classOf('App\Right', extends: ['Vendor\Unparsed']),
        );

        self::assertSame(Membership::Unknown, $classGraph->isA('App\Bottom', 'App\Unrelated'));
        self::assertSame(Membership::Unknown, $classGraph->hasAncestor('App\Bottom', 'App\Unrelated'));
    }

    public function test_a_trait_used_by_a_trait_is_not_a_match(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Foo', traits: ['App\Outer']),
            $this->classOf('App\Outer', traits: ['App\Inner']),
            $this->classOf('App\Inner'),
        );

        foreach (['App\Foo', 'App\Outer'] as $user) {
            self::assertSame(Membership::No, $classGraph->isA($user, 'App\Inner'));
            self::assertSame(Membership::No, $classGraph->hasAncestor($user, 'App\Inner'));
        }
    }

    public function test_an_unparsed_trait_leaves_nothing_unknown(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo', traits: ['Vendor\Unparsed']));

        self::assertSame(Membership::No, $classGraph->isA('App\Foo', 'App\Unrelated'));
        self::assertSame(Membership::No, $classGraph->hasAncestor('App\Foo', 'App\Unrelated'));
    }

    /** @dataProvider provideTraitConflicts */
    public function test_two_traits_with_the_same_method_do_not_change_the_answers(string $use): void
    {
        $files = (new InMemoryFileRepository())->withFile('src/Foo.php', <<<PHP
            <?php
            namespace App;
            interface Iface {}
            trait A { public function run() {} }
            trait B { public function run() {} }
            class Foo implements Iface { $use }
            PHP);

        $parsed = (new RepositoryParser($files))->parse(TargetPhpVersion::create('8.5'));
        $classGraph = ClassGraphFixture::create(...$parsed->classes);

        self::assertSame(Membership::Yes, $classGraph->isA('App\Foo', 'App\Iface'));
        self::assertSame(Membership::No, $classGraph->isA('App\Foo', 'App\A'));
        self::assertSame(Membership::No, $classGraph->isA('App\Foo', 'App\B'));
    }

    public static function provideTraitConflicts(): iterable
    {
        yield 'resolved' => ['use A, B { A::run insteadof B; }'];
        yield 'left for PHP to refuse' => ['use A, B;'];
    }

    /** @dataProvider provideCycles */
    public function test_a_cycle_is_followed_once_around(ParsedClass ...$classes): void
    {
        $classGraph = ClassGraphFixture::create(...$classes);

        self::assertSame(Membership::No, $classGraph->isA('App\A', 'App\Unrelated'));
        self::assertSame(Membership::No, $classGraph->hasAncestor('App\A', 'App\Unrelated'));
    }

    public static function provideCycles(): iterable
    {
        yield 'a class extending itself' => [
            self::classOf('App\A', extends: ['App\A']),
        ];
        yield 'two classes extending each other' => [
            self::classOf('App\A', extends: ['App\B']),
            self::classOf('App\B', extends: ['App\A']),
        ];
        yield 'interfaces extending each other' => [
            self::classOf('App\A', extends: ['App\Plain', 'App\B']),
            self::classOf('App\B', extends: ['App\C']),
            self::classOf('App\C', extends: ['App\A']),
            self::classOf('App\Plain'),
        ];
        yield 'a cycle further up' => [
            self::classOf('App\A', extends: ['App\B']),
            self::classOf('App\B', extends: ['App\C']),
            self::classOf('App\C', extends: ['App\B']),
        ];
    }

    public function test_a_cycle_does_not_hide_what_is_reached_beside_it(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\A', extends: ['App\B']),
            $this->classOf('App\B', extends: ['App\A', 'App\Top']),
            $this->classOf('App\Top'),
        );

        self::assertSame(Membership::Yes, $classGraph->isA('App\A', 'App\Top'));
        self::assertSame(Membership::Yes, $classGraph->hasAncestor('App\A', 'App\Top'));
    }

    public function test_an_unparsed_parent_beside_a_cycle_is_still_unknown(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\A', extends: ['App\B']),
            $this->classOf('App\B', extends: ['App\A', 'Vendor\Unparsed']),
        );

        self::assertSame(Membership::Unknown, $classGraph->isA('App\A', 'App\Unrelated'));
        self::assertSame(Membership::Unknown, $classGraph->hasAncestor('App\A', 'App\Unrelated'));
    }

    public function test_a_trait_is_used_by_the_class_that_declares_it(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo', traits: ['Vendor\Unparsed']));

        self::assertSame(Membership::Yes, $classGraph->usesTrait('App\Foo', 'Vendor\Unparsed'));
    }

    public function test_a_trait_of_a_parent_is_used_by_its_children(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Child', extends: ['App\Base']),
            $this->classOf('App\Base', traits: ['App\Loggable']),
        );

        self::assertSame(Membership::Yes, $classGraph->usesTrait('App\Child', 'App\Loggable'));
    }

    public function test_a_trait_used_by_a_trait_of_a_parent_is_used_by_its_children(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Child', extends: ['App\Base']),
            $this->classOf('App\Base', traits: ['App\Outer']),
            $this->classOf('App\Outer', traits: ['App\Inner']),
        );

        self::assertSame(Membership::Yes, $classGraph->usesTrait('App\Child', 'App\Inner'));
    }

    public function test_a_parent_is_not_a_trait_in_use(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Child', extends: ['App\Base']),
            $this->classOf('App\Base'),
        );

        self::assertSame(Membership::No, $classGraph->usesTrait('App\Child', 'App\Base'));
    }

    public function test_a_trait_does_not_use_itself(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Loggable'));

        self::assertSame(Membership::No, $classGraph->usesTrait('App\Loggable', 'App\Loggable'));
    }

    public function test_an_unparsed_parent_or_trait_makes_another_trait_unknown(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\Child', extends: ['Vendor\Unparsed']),
            $this->classOf('App\Foo', traits: ['Vendor\Unparsed']),
        );

        self::assertSame(Membership::Unknown, $classGraph->usesTrait('App\Child', 'App\Loggable'));
        self::assertSame(Membership::Unknown, $classGraph->usesTrait('App\Foo', 'App\Loggable'));
    }

    public function test_an_unparsed_interface_leaves_no_trait_unknown(): void
    {
        $classGraph = ClassGraphFixture::create($this->classOf('App\Foo', implements: ['Vendor\Unparsed']));

        self::assertSame(Membership::No, $classGraph->usesTrait('App\Foo', 'App\Loggable'));
    }

    public function test_traits_using_each_other_are_followed_once_around(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\A', traits: ['App\B']),
            $this->classOf('App\B', traits: ['App\A']),
        );

        self::assertSame(Membership::No, $classGraph->usesTrait('App\A', 'App\Unrelated'));
    }

    public function test_what_is_missing_is_named_at_any_distance(): void
    {
        $classGraph = ClassGraphFixture::create(
            $this->classOf('App\A', extends: ['App\B'], traits: ['App\T']),
            $this->classOf('App\B', extends: ['Vendor\Gone'], implements: ['Countable', 'App\A']),
            $this->classOf('App\T', traits: ['Vendor\AlsoGone']),
        );

        self::assertSame(['Vendor\AlsoGone', 'Vendor\Gone'], $classGraph->findMissingAncestors('App\A'));
    }

    private static function classOf(string $fqcn, array $extends = [], array $implements = [], array $traits = []): ParsedClass
    {
        return new ParsedClass(
            fqcn: $fqcn,
            line: 1,
            filePath: 'test.php',
            kind: ClassKind::RegularClass,
            extends: new TypeReferences(...\array_map(static fn ($n) => new TypeReference($n, 1), $extends)),
            implements: new TypeReferences(...\array_map(static fn ($n) => new TypeReference($n, 1), $implements)),
            traits: new TypeReferences(...\array_map(static fn ($n) => new TypeReference($n, 1), $traits)),
            dependencies: new Dependencies(),
            attributes: new TypeReferences(),
            docBlock: null,
            isFinal: false,
            isReadonly: false,
            isAbstract: false,
        );
    }
}
