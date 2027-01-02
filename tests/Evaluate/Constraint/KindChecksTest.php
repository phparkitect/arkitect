<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate\Constraint;

use Arkitect\Evaluate\Constraint\Constraint;
use Arkitect\Evaluate\Constraint\IsClass;
use Arkitect\Evaluate\Constraint\IsEnum;
use Arkitect\Evaluate\Constraint\IsInterface;
use Arkitect\Evaluate\Constraint\IsTrait;
use Arkitect\Parser\ClassKind;
use Arkitect\Tests\ClassGraphFixture;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

final class KindChecksTest extends TestCase
{
    /** @return iterable<string, array{Constraint, ClassKind, string}> */
    public static function checks(): iterable
    {
        yield 'class' => [new IsClass(), ClassKind::RegularClass, 'is not a class'];
        yield 'interface' => [new IsInterface(), ClassKind::Interface, 'is not an interface'];
        yield 'trait' => [new IsTrait(), ClassKind::Trait, 'is not a trait'];
        yield 'enum' => [new IsEnum(), ClassKind::Enum, 'is not an enum'];
    }

    /** @dataProvider checks */
    public function test_the_required_kind_produces_no_violations(Constraint $constraint, ClassKind $required): void
    {
        $class = ParsedClassFixture::create('App\Foo', kind: $required);

        self::assertCount(0, $constraint->evaluate($class, ClassGraphFixture::create())->violations);
    }

    /** @dataProvider checks */
    public function test_every_other_kind_produces_a_violation_at_its_declaration(
        Constraint $constraint,
        ClassKind $required,
        string $detail,
    ): void {
        foreach (ClassKind::cases() as $kind) {
            if ($kind === $required) {
                continue;
            }

            $class = ParsedClassFixture::create('App\Foo', kind: $kind, line: 12);

            $violations = iterator_to_array($constraint->evaluate($class, ClassGraphFixture::create())->violations);

            self::assertCount(1, $violations, $kind->name);
            self::assertSame($detail, $violations[0]->detail);
            self::assertSame($constraint::class, $violations[0]->constraint);
            self::assertSame(12, $violations[0]->line);
        }
    }
}
