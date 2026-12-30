<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate;

use Arkitect\Evaluate\NamespacePattern;
use PHPUnit\Framework\TestCase;

final class NamespacePatternTest extends TestCase
{
    public function test_a_namespace_contains_the_classes_declared_in_it_and_beneath_it(): void
    {
        $pattern = new NamespacePattern('App\Domain\\');

        self::assertTrue($pattern->contains('App\Domain\Order'));
        self::assertTrue($pattern->contains('App\Domain\Deeply\Nested\Thing'));
    }

    /**
     * PHP lets a class and a namespace share a name, and a rule about
     * namespaces means the namespace.
     */
    public function test_a_namespace_does_not_contain_the_class_that_shares_its_name(): void
    {
        self::assertFalse((new NamespacePattern('App\Domain\\'))->contains('App\Domain'));
    }

    public function test_a_namespace_does_not_contain_a_sibling_sharing_its_prefix(): void
    {
        self::assertFalse((new NamespacePattern('App\Domain\\'))->contains('App\DomainEvents\Something'));
    }

    public function test_a_wildcard_namespace_contains_what_is_beneath_it_too(): void
    {
        $pattern = new NamespacePattern('App\*\Domain\\');

        self::assertTrue($pattern->contains('App\Billing\Domain\Invoice'));
        self::assertTrue($pattern->contains('App\Billing\Domain\Model\Invoice'));
        self::assertFalse($pattern->contains('App\Modules\Billing\Domain\Invoice'));
    }

    public function test_a_star_namespace_does_not_contain_what_is_declared_directly_above_it(): void
    {
        self::assertFalse((new NamespacePattern('App\*\\'))->contains('App\Kernel'));
        self::assertTrue((new NamespacePattern('App\*\\'))->contains('App\Http\Kernel'));
    }

    public function test_a_namespace_without_the_trailing_separator_is_rejected(): void
    {
        $this->expectExceptionMessage("'App\Clock': namespaces must end with a backslash, as in 'App\Clock\\\\'.");

        new NamespacePattern('App\Clock');
    }

    public function test_the_separator_alone_is_not_a_namespace(): void
    {
        $this->expectExceptionMessage("'\\': names are written with ");

        new NamespacePattern('\\');
    }

    public function test_the_rejection_shows_what_was_given_not_what_was_normalized(): void
    {
        $this->expectExceptionMessage("'\App\Foo**\\': ");

        new NamespacePattern('\App\Foo**\\');
    }

    public function test_an_invalid_pattern_is_rejected(): void
    {
        $this->expectExceptionMessage('/^App/');

        new NamespacePattern('/^App/');
    }
}
