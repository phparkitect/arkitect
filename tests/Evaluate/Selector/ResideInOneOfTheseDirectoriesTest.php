<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Selector;

use Arkitect\Evaluate\Selector\ResideInOneOfTheseDirectories;
use Arkitect\Evaluate\Selector\Selection;
use Arkitect\Resolve\ParsedClassGraph;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class ResideInOneOfTheseDirectoriesTest extends TestCase
{
    public function test_a_class_in_any_of_them_is_selected(): void
    {
        $selector = new ResideInOneOfTheseDirectories(['src/Domain', 'src/Application']);

        self::assertSame(Selection::Yes, $this->select($selector, 'App\Domain\Order', 'src/Domain/Order.php'));
        self::assertSame(Selection::Yes, $this->select($selector, 'App\Application\PlaceOrder', 'src/Application/PlaceOrder.php'));
    }

    public function test_a_class_in_none_of_them_is_not_selected(): void
    {
        $selector = new ResideInOneOfTheseDirectories(['src/Domain', 'src/Application']);

        self::assertSame(Selection::No, $this->select($selector, 'App\Infra\Db', 'src/Infra/Db/Connection.php'));
    }

    public function test_the_directories_keep_the_matching_rules_of_a_single_one(): void
    {
        $selector = new ResideInOneOfTheseDirectories(['src/Domain', 'packages/*/src']);

        self::assertSame(Selection::Yes, $this->select($selector, 'Acme\Billing\Invoice', 'packages/billing/src/Invoice.php'));
        self::assertSame(Selection::No, $this->select($selector, 'App\DomainEvents\Placed', 'src/DomainEvents/Placed.php'));
    }

    public function test_an_empty_list_selects_nothing(): void
    {
        self::assertSame(Selection::No, $this->select(new ResideInOneOfTheseDirectories([]), 'App\Domain\Order', 'src/Domain/Order.php'));
    }

    private function select(ResideInOneOfTheseDirectories $selector, string $fqcn, string $filePath): Selection
    {
        return $selector->matches(ParsedClassFixture::create($fqcn, filePath: $filePath), new ParsedClassGraph());
    }
}
