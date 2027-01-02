<?php

declare(strict_types=1);

namespace Arkitect\Tests\Parser;

use Arkitect\Parser\DuplicateClass;
use Arkitect\Parser\DuplicateClasses;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class DuplicateClassesTest extends TestCase
{
    public function test_a_name_declared_in_two_files_is_one_duplicate_with_both_places(): void
    {
        $duplicates = iterator_to_array(DuplicateClasses::among(
            ParsedClassFixture::create('App\Order', filePath: 'src/Order.php', line: 3),
            ParsedClassFixture::create('App\Invoice', filePath: 'src/Invoice.php'),
            ParsedClassFixture::create('App\Order', filePath: 'lib/Order.php', line: 5),
        ));

        self::assertCount(1, $duplicates);
        self::assertSame('App\Order', $duplicates[0]->fqcn);
        self::assertSame(
            ['src/Order.php:3', 'lib/Order.php:5'],
            \array_map(static fn ($c) => $c->filePath.':'.$c->line, $duplicates[0]->declarations)
        );
    }

    public function test_distinct_names_are_no_duplicate(): void
    {
        self::assertCount(0, DuplicateClasses::among(
            ParsedClassFixture::create('App\Order'),
            ParsedClassFixture::create('App\Invoice'),
        ));
    }

    public function test_two_declarations_in_one_file_are_no_duplicate(): void
    {
        self::assertCount(0, DuplicateClasses::among(
            ParsedClassFixture::create('App\Order', filePath: 'src/Order.php', line: 3),
            ParsedClassFixture::create('App\Order', filePath: 'src/Order.php', line: 9),
        ));
    }

    public function test_two_different_classes_are_not_one_duplicate(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DuplicateClass(ParsedClassFixture::create('App\Order'), ParsedClassFixture::create('App\Invoice'));
    }
}
