<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Selector;

use Arkitect\Evaluate\Selector\IsNotAbstract;
use Arkitect\Evaluate\Selector\IsNotFinal;
use Arkitect\Evaluate\Selector\Selection;
use Arkitect\Parser\ClassParser;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Tests\ClassGraphFixture;
use PHPUnit\Framework\TestCase;

/** Parsed from source, because what an interface and an enum already are is not written on them. */
final class ModifierSelectorsTest extends TestCase
{
    /** @return iterable<string, array{string, Selection, Selection}> */
    public static function declarations(): iterable
    {
        yield 'class' => ['class Foo {}', Selection::Yes, Selection::Yes];
        yield 'abstract class' => ['abstract class Foo {}', Selection::No, Selection::Yes];
        yield 'final class' => ['final class Foo {}', Selection::Yes, Selection::No];
        yield 'interface' => ['interface Foo {}', Selection::No, Selection::Yes];
        yield 'trait' => ['trait Foo {}', Selection::Yes, Selection::Yes];
        yield 'enum' => ['enum Foo {}', Selection::Yes, Selection::No];
    }

    /** @dataProvider declarations */
    public function test_what_is_already_abstract_or_final_is_left_out(
        string $declaration,
        Selection $notAbstract,
        Selection $notFinal,
    ): void {
        $class = (new ClassParser())->parse('<?php '.$declaration, 'Foo.php', TargetPhpVersion::create('8.5'))->classes[0];

        self::assertSame($notAbstract, (new IsNotAbstract())->matches($class, ClassGraphFixture::create()));
        self::assertSame($notFinal, (new IsNotFinal())->matches($class, ClassGraphFixture::create()));
    }
}
