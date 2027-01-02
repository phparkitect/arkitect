<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Constraint;

use Arkitect\Evaluate\Constraint\Depth;
use Arkitect\Evaluate\Constraint\Extend;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class ExtendTest extends TestCase
{
    public function test_a_declared_parent_satisfies_the_default_transitive_check(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['App\Base']);

        $violations = (new Extend('App\Base'))->evaluate($class, ClassGraphFixture::create($class))->violations;

        self::assertCount(0, $violations);
    }

    public function test_a_grandparent_satisfies_the_transitive_check(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['App\Middle']);
        $graph = ClassGraphFixture::create($class, ParsedClassFixture::create('App\Middle', extends: ['App\Base']));

        $violations = (new Extend('App\Base'))->evaluate($class, $graph)->violations;

        self::assertCount(0, $violations);
    }

    /**
     * Extend follows the extends chain only. An interface reached through
     * `implements` is something the class *is*, not something it extends —
     * that question is IsA's, and conflating them would make Extend a
     * synonym for it.
     */
    public function test_an_implemented_interface_is_not_something_the_class_extends(): void
    {
        $class = ParsedClassFixture::create('App\Service', implements: ['App\Contract']);

        $violations = (new Extend('App\Contract'))->evaluate($class, ClassGraphFixture::create($class))->violations;

        self::assertCount(1, $violations);
        self::assertSame('does not extend App\Contract', iterator_to_array($violations)[0]->detail);
    }

    public function test_direct_depth_rejects_a_grandparent(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['App\Middle']);
        $graph = ClassGraphFixture::create($class, ParsedClassFixture::create('App\Middle', extends: ['App\Base']));

        $violations = (new Extend('App\Base', Depth::Direct))->evaluate($class, $graph)->violations;

        self::assertCount(1, $violations);
        self::assertSame('does not directly extend App\Base', iterator_to_array($violations)[0]->detail);
    }

    public function test_direct_depth_accepts_the_declared_parent(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['App\Base']);

        $violations = (new Extend('App\Base', Depth::Direct))->evaluate($class, ClassGraphFixture::create())->violations;

        self::assertCount(0, $violations);
    }

    public function test_the_target_itself_is_let_through(): void
    {
        $class = ParsedClassFixture::create('App\Base');

        $violations = (new Extend('App\Base'))->evaluate($class, ClassGraphFixture::create($class))->violations;

        self::assertCount(0, $violations);
    }

    public function test_direct_depth_does_not_let_the_target_itself_through(): void
    {
        $class = ParsedClassFixture::create('App\Base');

        $violations = (new Extend('App\Base', Depth::Direct))->evaluate($class, ClassGraphFixture::create($class))->violations;

        self::assertCount(1, $violations);
    }

    public function test_a_declared_parent_that_was_never_parsed_still_resolves(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['Vendor\NeverParsed']);

        $violations = (new Extend('Vendor\NeverParsed'))->evaluate($class, ClassGraphFixture::create($class))->violations;

        self::assertCount(0, $violations);
    }

    public function test_an_unresolvable_chain_goes_to_the_unresolved_channel(): void
    {
        $class = ParsedClassFixture::create('App\Child', extends: ['Vendor\NeverParsed']);

        $outcome = (new Extend('App\Base'))->evaluate($class, ClassGraphFixture::create($class));

        self::assertCount(0, $outcome->violations);
        self::assertCount(1, $outcome->unresolved);
        self::assertSame(
            'cannot be checked against App\Base',
            iterator_to_array($outcome->unresolved)[0]->detail
        );
    }
}
