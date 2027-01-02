<?php

declare(strict_types=1);

namespace Arkitect\Tests\Parser;

use Arkitect\Parser\ClassKind;
use Arkitect\Parser\ClassParser;
use Arkitect\Parser\TargetPhpVersion;
use PHPUnit\Framework\TestCase;

final class CollectTest extends TestCase
{
    public function test_a_file_with_no_class_produces_no_classes(): void
    {
        $result = (new ClassParser())->parse('<?php $x = 1;', 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame([], $result->classes);
    }

    public function test_a_single_class_is_collected_by_its_name(): void
    {
        $result = (new ClassParser())->parse('<?php namespace App; class Foo {}', 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(1, $result->classes);
        self::assertSame('App\Foo', $result->classes[0]->fqcn);
    }

    public function test_a_constructor_param_type_is_a_dependency_of_its_class(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\Db;

            class Repo
            {
                public function __construct(Db $db) {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(1, $result->classes);
        self::assertSame(['App\Infra\Db'], $this->names($result->classes[0]->dependencies));
    }

    public function test_a_top_level_function_parameter_does_not_leak_into_the_next_class(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\Alpha;

            function helper(Alpha $a): void {}

            class Innocent
            {
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(1, $result->classes);
        self::assertSame('App\Innocent', $result->classes[0]->fqcn);
        self::assertCount(0, $result->classes[0]->dependencies);
    }

    public function test_declarations_are_found_at_every_depth_and_keep_their_own_dependencies(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\Alpha;
            use App\Infra\Beta;
            use App\Infra\Gamma;

            function outer(Alpha $a): void
            {
                class InFunction
                {
                    public function run(Beta $b): void
                    {
                        function inMethod(): void {}
                    }
                }
            }

            if (true) {
                class InCondition
                {
                    public Gamma $c;
                }
            }

            class Last {}
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(['App\outer', 'App\inMethod'], $result->functions);
        self::assertSame(
            ['App\InFunction' => ['App\Infra\Beta'], 'App\InCondition' => ['App\Infra\Gamma'], 'App\Last' => []],
            \array_map(fn ($class) => $this->names($class->dependencies), array_column($result->classes, null, 'fqcn'))
        );
    }

    public function test_extends_and_implements_are_dependencies(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Base;
            use App\Contract;

            class Foo extends Base implements Contract
            {
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        $class = $result->classes[0];
        self::assertSame(['App\Base'], $this->names($class->extends));
        self::assertSame(['App\Contract'], $this->names($class->implements));
        self::assertSame(['App\Base', 'App\Contract'], $this->names($class->dependencies));
    }

    public function test_trait_use_is_a_dependency(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Loggable;

            class Foo
            {
                use Loggable;
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        $class = $result->classes[0];
        self::assertSame(['App\Loggable'], $this->names($class->traits));
        self::assertSame(['App\Loggable'], $this->names($class->dependencies));
    }

    public function test_a_trait_used_by_an_anonymous_class_is_only_a_dependency_of_the_enclosing_one(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;

            class Foo
            {
                use Own;

                public function make(): object
                {
                    return new class { use Loggable; };
                }
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        $class = $result->classes[0];
        self::assertSame(['App\Own'], $this->names($class->traits));
        self::assertSame(['App\Own', 'App\Loggable'], $this->names($class->dependencies));
    }

    public function test_interface_enum_and_trait_are_collected_and_flagged(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\A;
            use App\HasLabel;

            interface Iface extends A {}
            trait Trt {}
            enum Status implements HasLabel { case Active; }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(3, $result->classes);

        $iface = $result->classes[0];
        self::assertSame('App\Iface', $iface->fqcn);
        self::assertSame(ClassKind::Interface, $iface->kind);
        self::assertSame(['App\A'], $this->names($iface->extends));

        $trait = $result->classes[1];
        self::assertSame(ClassKind::Trait, $trait->kind);

        $enum = $result->classes[2];
        self::assertSame(ClassKind::Enum, $enum->kind);
        self::assertSame(['App\HasLabel'], $this->names($enum->implements));
    }

    public function test_anonymous_class_dependencies_attach_to_the_enclosing_class(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Contract;

            class Factory
            {
                public function make(): object
                {
                    return new class implements Contract {};
                }
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(1, $result->classes);
        self::assertSame('App\Factory', $result->classes[0]->fqcn);
        self::assertSame(['App\Contract'], $this->names($result->classes[0]->dependencies));
    }

    public function test_use_function_and_use_const_are_not_dependencies(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use function array_map;
            use const App\Infra\SOME_CONST;
            use App\Infra\Db;

            class Repo
            {
                public function __construct(Db $db) {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(['App\Infra\Db'], $this->names($result->classes[0]->dependencies));
    }

    public function test_property_hook_does_not_prevent_the_property_type_from_being_a_dependency(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\Money;

            class Product
            {
                public Money $price {
                    get => $this->price;
                    set(Money $value) {
                        $this->price = $value;
                    }
                }
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(1, $result->classes);
        // two independent references: the property's own type, and the
        // set-hook's parameter type — not deduplicated, same as any other
        // type referenced twice in a class (e.g. two constructor params of
        // the same type also produce two entries)
        self::assertSame(
            ['App\Infra\Money', 'App\Infra\Money'],
            $this->names($result->classes[0]->dependencies)
        );
    }

    public function test_at_throws_with_a_fully_qualified_name_is_a_dependency(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;

            class Repo
            {
                /**
                 * @throws \App\Infra\DbException
                 */
                public function save(): void {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(['App\Infra\DbException'], $this->names($result->classes[0]->dependencies));
    }

    public function test_at_throws_with_a_short_name_resolves_via_the_files_use_import(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\DbException;

            class Repo
            {
                /**
                 * @throws DbException
                 */
                public function save(): void {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(['App\Infra\DbException'], $this->names($result->classes[0]->dependencies));
    }

    public function test_at_throws_with_an_unimported_short_name_is_not_guessed(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;

            class Repo
            {
                /**
                 * @throws DbException
                 */
                public function save(): void {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(0, $result->classes[0]->dependencies);
    }

    public function test_at_throws_with_a_union_resolves_each_member(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\DbException;
            use App\Infra\NetworkException;

            class Repo
            {
                /**
                 * @throws DbException|NetworkException
                 */
                public function save(): void {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(
            ['App\Infra\DbException', 'App\Infra\NetworkException'],
            $this->names($result->classes[0]->dependencies)
        );
    }

    public function test_a_docblock_type_is_reported_at_the_line_of_its_own_tag(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\DbException;
            use App\Infra\Row;

            class Repo
            {
                /**
                 * Saves the thing.
                 *
                 * @param list<Row> $rows
                 * @throws DbException
                 */
                public function save(array $rows): void {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(
            ['App\Infra\Row:11', 'App\Infra\DbException:12'],
            \array_map(
                static fn ($t) => $t->name.':'.$t->line,
                [...$result->classes[0]->dependencies]
            )
        );
    }

    public function test_a_use_function_import_does_not_resolve_a_docblock_name(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use function App\Infra\assert;

            class Repo
            {
                /**
                 * @param assert $thing
                 */
                public function save($thing): void {}
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(0, $result->classes[0]->dependencies);
    }

    public function test_a_syntax_error_produces_a_parsing_error_instead_of_throwing(): void
    {
        $result = (new ClassParser())->parse('<?php class {{{ broken', 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame([], $result->classes);
        self::assertNotEmpty($result->errors);
        self::assertSame('test.php', $result->errors[0]->filePath);
    }

    public function test_docblock_raw_text_is_captured(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;

            /**
             * @Assert\NotBlank
             */
            class Repo
            {
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertStringContainsString('@Assert\NotBlank', (string) $result->classes[0]->docBlock);
    }

    public function test_a_static_property_is_a_dependency_on_its_class(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use App\Infra\Db;

            class Repo
            {
                private static int $count = 0;

                public function run(): void
                {
                    Db::$connection = null;
                    self::$count++;
                }
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(['App\Infra\Db'], $this->names($result->classes[0]->dependencies));
    }

    public function test_a_called_function_is_a_dependency_at_the_line_of_the_call(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;
            use function App\Infra\connect;
            use function App\Infra\{disconnect as close};

            class Repo
            {
                public function run(): void
                {
                    connect();
                    close();
                    \App\Infra\ping();
                    Sub\touch();
                    $first = connect(...);
                }
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertSame(
            ['App\Infra\connect():10', 'App\Infra\disconnect():11', 'App\Infra\ping():12', 'App\Sub\touch():13', 'App\Infra\connect():14'],
            \array_map(
                static fn ($d) => $d->toString().':'.$d->line,
                [...$result->classes[0]->dependencies]
            )
        );
    }

    public function test_a_call_that_names_no_function_is_not_a_dependency(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;

            class Repo
            {
                public function run(callable $f): void
                {
                    $f();
                    (static fn () => 1)();
                    $this->run($f);
                }
            }
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(0, $result->classes[0]->dependencies);
    }

    public function test_a_call_outside_any_class_belongs_to_none(): void
    {
        $result = (new ClassParser())->parse(<<<'PHP'
            <?php
            namespace App;

            function helper(): void { \App\Infra\connect(); }
            helper();

            class Innocent {}
            PHP, 'test.php', TargetPhpVersion::create('8.5'));

        self::assertCount(0, $result->classes[0]->dependencies);
    }

    /** @return list<string> */
    private function names(iterable $refs): array
    {
        return \array_map(static fn ($t) => $t->name, [...$refs]);
    }
}
