<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Selector;

use Arkitect\Evaluate\Selector\NotResideInOneOfTheseNamespaces;
use Arkitect\Evaluate\Selector\Selection;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class NotResideInOneOfTheseNamespacesTest extends TestCase
{
    public function test_a_class_in_none_of_them_is_selected(): void
    {
        $selector = new NotResideInOneOfTheseNamespaces(['App\Domain\\', 'App\Application\\']);

        self::assertSame(Selection::Yes, $this->select($selector, 'App\Infra\Db'));
    }

    public function test_a_class_in_any_of_them_is_not_selected(): void
    {
        $selector = new NotResideInOneOfTheseNamespaces(['App\Domain\\', 'App\Application\\']);

        self::assertSame(Selection::No, $this->select($selector, 'App\Domain\Order'));
        self::assertSame(Selection::No, $this->select($selector, 'App\Application\PlaceOrder'));
    }

    public function test_the_namespaces_keep_the_matching_rules_of_a_single_one(): void
    {
        $selector = new NotResideInOneOfTheseNamespaces(['App\Domain\\', 'App\**\Http\\']);

        self::assertSame(Selection::No, $this->select($selector, 'App\Modules\Billing\Http\Controller'));
        self::assertSame(Selection::Yes, $this->select($selector, 'App\DomainEvents\Placed'));
    }

    public function test_an_empty_list_leaves_nothing_out(): void
    {
        self::assertSame(Selection::Yes, $this->select(new NotResideInOneOfTheseNamespaces([]), 'App\Domain\Order'));
    }

    private function select(NotResideInOneOfTheseNamespaces $selector, string $fqcn): Selection
    {
        return $selector->matches(ParsedClassFixture::create($fqcn), ClassGraphFixture::create());
    }
}
