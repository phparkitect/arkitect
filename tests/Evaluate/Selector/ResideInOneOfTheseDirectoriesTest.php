<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Selector;

use Arkitect\Evaluate\Selector\ResideInOneOfTheseDirectories;
use Arkitect\Evaluate\Selector\Selection;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class ResideInOneOfTheseDirectoriesTest extends TestCase
{
    public function test_a_class_written_in_any_of_them_is_selected(): void
    {
        $selector = new ResideInOneOfTheseDirectories(['src/Domain', 'src/Application']);

        self::assertSame(Selection::Yes, $this->select($selector, 'src/Domain/Order.php'));
        self::assertSame(Selection::Yes, $this->select($selector, 'src/Application/PlaceOrder.php'));
    }

    public function test_a_class_written_in_none_of_them_is_not_selected(): void
    {
        $selector = new ResideInOneOfTheseDirectories(['src/Domain', 'src/Application']);

        self::assertSame(Selection::No, $this->select($selector, 'src/Infra/Db.php'));
    }

    public function test_the_directories_keep_the_matching_rules_of_a_single_one(): void
    {
        $selector = new ResideInOneOfTheseDirectories(['src/Domain', 'packages/*/src']);

        self::assertSame(Selection::Yes, $this->select($selector, 'packages/billing/src/Http/Controller.php'));
        self::assertSame(Selection::No, $this->select($selector, 'packages/billing/tests/InvoiceTest.php'));
        self::assertSame(Selection::No, $this->select($selector, 'src/DomainEvents/Placed.php'));
    }

    public function test_an_empty_list_selects_nothing(): void
    {
        self::assertSame(Selection::No, $this->select(new ResideInOneOfTheseDirectories([]), 'src/Domain/Order.php'));
    }

    private function select(ResideInOneOfTheseDirectories $selector, string $filePath): Selection
    {
        return $selector->matches(ParsedClassFixture::create('App\Order', filePath: $filePath), ClassGraphFixture::create());
    }
}
