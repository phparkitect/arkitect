<?php

declare(strict_types=1);

namespace Arkitect\Tests;

use Arkitect\DirectoryPatterns;
use Arkitect\Parser\RepositoryParser;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Tests\FileSystem\InMemoryFileRepository;
use PHPUnit\Framework\TestCase;

final class ProjectParserTest extends TestCase
{
    public function test_an_empty_repository_produces_no_classes(): void
    {
        $result = (new RepositoryParser(new InMemoryFileRepository()))->parse(TargetPhpVersion::create('8.5'));

        self::assertSame([], $result->classes);
        self::assertSame([], $result->errors);
    }

    public function test_a_php_file_with_a_class_is_found_with_its_repository_path(): void
    {
        $files = (new InMemoryFileRepository())->withFile('src/Foo.php', "<?php\nnamespace App;\nclass Foo {}\n");

        $result = (new RepositoryParser($files))->parse(TargetPhpVersion::create('8.5'));

        self::assertCount(1, $result->classes);
        self::assertSame('App\Foo', $result->classes[0]->fqcn);
        self::assertSame('src/Foo.php', $result->classes[0]->filePath);
    }

    public function test_files_from_multiple_paths_are_all_found(): void
    {
        $files = (new InMemoryFileRepository())
            ->withFile('src/Domain/Order.php', "<?php\nnamespace App\\Domain;\nclass Order {}\n")
            ->withFile('src/Infra/Db/Connection.php', "<?php\nnamespace App\\Infra\\Db;\nclass Connection {}\n");

        $result = (new RepositoryParser($files))->parse(TargetPhpVersion::create('8.5'));

        $fqcns = \array_map(static fn ($c) => $c->fqcn, $result->classes);
        sort($fqcns);
        self::assertSame(['App\Domain\Order', 'App\Infra\Db\Connection'], $fqcns);
    }

    public function test_a_syntax_error_in_one_file_produces_a_parsing_error_without_stopping_the_others(): void
    {
        $files = (new InMemoryFileRepository())
            ->withFile('src/Broken.php', '<?php class {{{ broken')
            ->withFile('src/Fine.php', "<?php\nnamespace App;\nclass Fine {}\n");

        $result = (new RepositoryParser($files))->parse(TargetPhpVersion::create('8.5'));

        self::assertCount(1, $result->classes);
        self::assertSame('App\Fine', $result->classes[0]->fqcn);
        self::assertNotEmpty($result->errors);
        self::assertSame('src/Broken.php', $result->errors[0]->filePath);
    }

    public function test_an_unreadable_file_produces_a_parsing_error_not_a_crash(): void
    {
        $files = (new InMemoryFileRepository())->withUnreadableFile('src/Locked.php');

        $result = (new RepositoryParser($files))->parse(TargetPhpVersion::create('8.5'));

        self::assertSame([], $result->classes);
        self::assertCount(1, $result->errors);
        self::assertSame('src/Locked.php', $result->errors[0]->filePath);
    }

    public function test_files_in_a_directory_not_to_be_scanned_are_never_read(): void
    {
        $files = (new InMemoryFileRepository())
            ->withFile('src/Fine.php', "<?php\nnamespace App;\nclass Fine {}\n")
            ->withFile('tests/fixtures/Broken.php', '<?php class {{{ broken')
            ->withUnreadableFile('tests/fixtures/deep/Locked.php')
            ->withFile('tests/fixtures/helpers.php', "<?php\nfunction helper() {}\n");

        $result = (new RepositoryParser($files, new DirectoryPatterns('tests/fixtures')))
            ->parse(TargetPhpVersion::create('8.5'));

        self::assertSame(['App\Fine'], \array_map(static fn ($c) => $c->fqcn, $result->classes));
        self::assertSame([], $result->functions);
        self::assertSame([], $result->errors);
    }

    public function test_a_call_without_a_namespace_is_global_when_the_project_declares_nothing_closer(): void
    {
        self::assertSame(['config()'], $this->functionsCalledIn('config();'));
    }

    public function test_a_call_without_a_namespace_is_the_function_declared_in_its_own(): void
    {
        self::assertSame(['App\Domain\Config()'], $this->functionsCalledIn(
            'Config();',
            "<?php\nnamespace App\\Domain;\nfunction config() {}\n"
        ));
    }

    public function test_a_method_is_not_a_declared_function(): void
    {
        self::assertSame(['config()'], $this->functionsCalledIn(
            'config();',
            "<?php\nnamespace App\\Domain;\nclass Settings { function config() {} }\n"
        ));
    }

    public function test_a_leading_separator_names_the_global_function_whatever_is_declared(): void
    {
        self::assertSame(['config()'], $this->functionsCalledIn(
            '\config();',
            "<?php\nnamespace App\\Domain;\nfunction config() {}\n"
        ));
    }

    /** @return list<string> */
    private function functionsCalledIn(string $body, string $otherFile = '<?php'): array
    {
        $files = (new InMemoryFileRepository())
            ->withFile('src/Order.php', "<?php\nnamespace App\\Domain;\nclass Order { function run() { $body } }\n")
            ->withFile('src/other.php', $otherFile);

        $classes = (new RepositoryParser($files))->parse(TargetPhpVersion::create('8.5'))->classes;
        $order = array_values(array_filter($classes, static fn ($c) => 'App\Domain\Order' === $c->fqcn))[0];

        return \array_map(static fn ($d) => $d->toString(), [...$order->dependencies]);
    }
}
