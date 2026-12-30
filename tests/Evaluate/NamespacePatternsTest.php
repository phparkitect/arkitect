<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate;

use Arkitect\Evaluate\NamespacePatterns;
use PHPUnit\Framework\TestCase;

final class NamespacePatternsTest extends TestCase
{
    public function test_a_name_declared_in_any_of_the_namespaces_is_contained(): void
    {
        $patterns = new NamespacePatterns('App\Domain\\', 'App\Application\\');

        self::assertTrue($patterns->contains('App\Domain\Order'));
        self::assertTrue($patterns->contains('App\Application\PlaceOrder'));
        self::assertFalse($patterns->contains('App\Infra\Db'));
    }

    public function test_no_patterns_contain_nothing(): void
    {
        self::assertFalse((new NamespacePatterns())->contains('App\Domain\Order'));
    }
}
