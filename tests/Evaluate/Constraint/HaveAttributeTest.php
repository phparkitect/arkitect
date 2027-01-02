<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Constraint;

use Arkitect\Evaluate\Constraint\HaveAttribute;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class HaveAttributeTest extends TestCase
{
    public function test_a_class_with_the_attribute_produces_no_violations(): void
    {
        $class = ParsedClassFixture::create('App\UserController', attributes: ['App\Other', 'App\AsController']);

        $violations = (new HaveAttribute('App\AsController'))->evaluate($class, ClassGraphFixture::create())->violations;

        self::assertCount(0, $violations);
    }

    public function test_a_class_without_the_attribute_produces_a_violation_at_its_declaration(): void
    {
        $class = ParsedClassFixture::create('App\UserController', attributes: ['App\Other'], line: 12);

        $violations = (new HaveAttribute('App\AsController'))->evaluate($class, ClassGraphFixture::create())->violations;

        self::assertCount(1, $violations);

        $violation = iterator_to_array($violations)[0];
        self::assertSame(HaveAttribute::class, $violation->constraint);
        self::assertSame('does not have the attribute App\AsController', $violation->detail);
        self::assertSame('App\AsController', $violation->key);
        self::assertSame(12, $violation->line);
    }

    public function test_an_attribute_of_the_parent_does_not_count(): void
    {
        $class = ParsedClassFixture::create('App\UserController', extends: ['App\Base']);
        $graph = ClassGraphFixture::create($class, ParsedClassFixture::create('App\Base', attributes: ['App\AsController']));

        self::assertCount(1, (new HaveAttribute('App\AsController'))->evaluate($class, $graph)->violations);
    }

    public function test_a_leading_separator_names_the_same_attribute(): void
    {
        $class = ParsedClassFixture::create('App\UserController', attributes: ['App\AsController']);

        $violations = (new HaveAttribute('\App\AsController'))->evaluate($class, ClassGraphFixture::create())->violations;

        self::assertCount(0, $violations);
    }
}
