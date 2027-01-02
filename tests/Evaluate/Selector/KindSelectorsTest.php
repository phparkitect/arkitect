<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Selector;

use Arkitect\Evaluate\Selector\IsClass;
use Arkitect\Evaluate\Selector\IsEnum;
use Arkitect\Evaluate\Selector\IsInterface;
use Arkitect\Evaluate\Selector\IsTrait;
use Arkitect\Evaluate\Selector\Selection;
use Arkitect\Evaluate\Selector\Selector;
use Arkitect\Parser\ClassKind;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class KindSelectorsTest extends TestCase
{
    /** @return iterable<string, array{Selector, ClassKind}> */
    public static function selectors(): iterable
    {
        yield 'class' => [new IsClass(), ClassKind::RegularClass];
        yield 'interface' => [new IsInterface(), ClassKind::Interface];
        yield 'trait' => [new IsTrait(), ClassKind::Trait];
        yield 'enum' => [new IsEnum(), ClassKind::Enum];
    }

    /** @dataProvider selectors */
    public function test_only_its_own_kind_is_selected(Selector $selector, ClassKind $selected): void
    {
        foreach (ClassKind::cases() as $kind) {
            $class = ParsedClassFixture::create('App\Foo', kind: $kind);

            self::assertSame(
                $kind === $selected ? Selection::Yes : Selection::No,
                $selector->matches($class, ClassGraphFixture::create()),
                $kind->name
            );
        }
    }

    public function test_an_abstract_class_is_a_class(): void
    {
        $class = ParsedClassFixture::create('App\Base', isAbstract: true);

        self::assertSame(Selection::Yes, (new IsClass())->matches($class, ClassGraphFixture::create()));
    }
}
