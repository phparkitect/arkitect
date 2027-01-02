<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Selector;

use Arkitect\Evaluate\Selector\HaveAttribute;
use Arkitect\Evaluate\Selector\Selection;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class HaveAttributeTest extends TestCase
{
    public function test_a_class_with_the_attribute_is_selected(): void
    {
        $class = ParsedClassFixture::create('App\UserController', attributes: ['App\Other', 'App\AsController']);

        self::assertSame(Selection::Yes, (new HaveAttribute('App\AsController'))->matches($class, ClassGraphFixture::create()));
    }

    public function test_a_class_without_the_attribute_is_not_selected(): void
    {
        $class = ParsedClassFixture::create('App\UserController', attributes: ['App\Other']);

        self::assertSame(Selection::No, (new HaveAttribute('App\AsController'))->matches($class, ClassGraphFixture::create()));
    }

    public function test_a_leading_separator_names_the_same_attribute(): void
    {
        $class = ParsedClassFixture::create('App\UserController', attributes: ['App\AsController']);

        self::assertSame(Selection::Yes, (new HaveAttribute('\App\AsController'))->matches($class, ClassGraphFixture::create()));
    }
}
