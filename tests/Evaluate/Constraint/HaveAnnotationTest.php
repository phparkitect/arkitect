<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Constraint;

use Arkitect\Evaluate\Constraint\HaveAnnotation;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class HaveAnnotationTest extends TestCase
{
    /** @dataProvider docBlocksWithTheAnnotation */
    public function test_a_class_with_the_annotation_produces_no_violations(string $docBlock): void
    {
        $class = ParsedClassFixture::create('App\OrderPlaced', docBlock: $docBlock);

        $violations = (new HaveAnnotation('@psalm-immutable'))->evaluate($class, ClassGraphFixture::create())->violations;

        self::assertCount(0, $violations);
    }

    /** @return iterable<string, array{string}> */
    public static function docBlocksWithTheAnnotation(): iterable
    {
        yield 'on one line' => ['/** @psalm-immutable */'];
        yield 'against the end of the comment' => ['/** @psalm-immutable*/'];
        yield 'among others' => ["/**\n * An order.\n *\n * @final\n * @psalm-immutable\n * @api\n */"];
        yield 'followed by text' => ["/**\n * @psalm-immutable because events never change\n */"];
        yield 'followed by punctuation' => ["/**\n * @psalm-immutable: events never change\n */"];
        yield 'at the end of a sentence' => ["/**\n * @psalm-immutable.\n */"];
        yield 'followed by arguments' => ["/**\n * @psalm-immutable(strict=true)\n */"];
        yield 'with Windows line endings' => ["/**\r\n * @psalm-immutable\r\n */"];
        yield 'without the leading stars' => ["/**\n  @psalm-immutable\n */"];
    }

    /** @dataProvider docBlocksWithoutTheAnnotation */
    public function test_a_class_without_the_annotation_produces_a_violation(?string $docBlock): void
    {
        $class = ParsedClassFixture::create('App\OrderPlaced', docBlock: $docBlock);

        $violations = (new HaveAnnotation('@psalm-immutable'))->evaluate($class, ClassGraphFixture::create())->violations;

        self::assertCount(1, $violations);
    }

    /** @return iterable<string, array{?string}> */
    public static function docBlocksWithoutTheAnnotation(): iterable
    {
        yield 'no docblock' => [null];
        yield 'a longer name' => ['/** @psalm-immutable-strict */'];
        yield 'a longer name with a colon' => ['/** @psalm-immutable:strict */'];
        yield 'a longer name with a dot' => ['/** @psalm-immutable.strict */'];
        yield 'a class name' => ['/** @psalm-immutable\Strict */'];
        yield 'a different case' => ['/** @Psalm-Immutable */'];
        yield 'mentioned in the text' => ["/**\n * Not yet @psalm-immutable.\n */"];
        yield 'mentioned inline' => ["/**\n * {@psalm-immutable}\n */"];
    }

    public function test_the_violation_is_reported_at_the_declaration_of_the_class(): void
    {
        $class = ParsedClassFixture::create('App\OrderPlaced', line: 12);

        $violations = (new HaveAnnotation('@psalm-immutable'))->evaluate($class, ClassGraphFixture::create())->violations;

        $violation = iterator_to_array($violations)[0];
        self::assertSame(HaveAnnotation::class, $violation->constraint);
        self::assertSame('does not have the annotation @psalm-immutable', $violation->detail);
        self::assertSame('@psalm-immutable', $violation->key);
        self::assertSame(12, $violation->line);
    }

    public function test_an_annotation_of_the_parent_does_not_count(): void
    {
        $class = ParsedClassFixture::create('App\OrderPlaced', extends: ['App\Event']);
        $graph = ClassGraphFixture::create($class, ParsedClassFixture::create('App\Event', docBlock: '/** @psalm-immutable */'));

        self::assertCount(1, (new HaveAnnotation('@psalm-immutable'))->evaluate($class, $graph)->violations);
    }

    /** @dataProvider classNames */
    public function test_an_annotation_that_names_a_class_is_rejected(string $annotation): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'$annotation': annotations that name a class cannot be checked, only plain ones, as in '@psalm-immutable'.");

        new HaveAnnotation($annotation);
    }

    /** @return iterable<array{string}> */
    public static function classNames(): iterable
    {
        yield ['@ORM\Entity'];
        yield ['@\Doctrine\ORM\Mapping\Entity'];
        yield ['Doctrine\ORM\Mapping\Entity'];
    }

    /** @dataProvider malformedAnnotations */
    public function test_anything_but_an_at_sign_and_a_name_is_rejected(string $annotation): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'$annotation': annotations are written as an @ and a name alone, as in '@psalm-immutable'.");

        new HaveAnnotation($annotation);
    }

    /** @return iterable<array{string}> */
    public static function malformedAnnotations(): iterable
    {
        yield [''];
        yield ['@'];
        yield ['psalm-immutable'];
        yield ['@throws Exception'];
        yield ['@Table(name="orders")'];
        yield ['@psalm-*'];
        yield ["@psalm-immutable\n"];
    }
}
