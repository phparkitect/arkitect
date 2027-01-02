<?php

declare(strict_types=1);

namespace Arkitect\Tests\OnDemand;

use Arkitect\DirectoryPatterns;
use Arkitect\OnDemand\UpFrontFiles;
use Arkitect\Parser\Dependency;
use Arkitect\Parser\ParsedClass;
use Arkitect\Parser\RepositoryParser;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Tests\FileSystem\InMemoryFileRepository;
use PHPUnit\Framework\TestCase;

final class UpFrontFilesTest extends TestCase
{
    public function test_only_the_dependencies_declaring_functions_are_read_up_front(): void
    {
        self::assertSame(
            ['src/Order.php', 'vendor/acme/functions.php'],
            iterator_to_array($this->files()->files(), false)
        );
    }

    public function test_a_call_reaches_a_function_declared_by_a_dependency(): void
    {
        $result = (new RepositoryParser($this->files()))->parse(TargetPhpVersion::create('8.1'));
        $order = array_values(array_filter($result->classes, static fn (ParsedClass $class) => 'App\Order' === $class->fqcn))[0];

        self::assertSame(
            ['App\config()', 'env()'],
            \array_map(static fn (Dependency $dependency) => $dependency->toString(), iterator_to_array($order->dependencies))
        );
    }

    private function files(): UpFrontFiles
    {
        return new UpFrontFiles(
            (new InMemoryFileRepository())
                ->withFile('src/Order.php', '<?php namespace App; class Order { function f() { config(); env(); } }')
                ->withFile('vendor/acme/Base.php', '<?php namespace Acme; class Base {}')
                ->withFile('vendor/acme/functions.php', '<?php namespace App; function config() {}'),
            new DirectoryPatterns('vendor'),
            new InMemoryDependencyIndex(functionFiles: ['vendor/acme/functions.php'])
        );
    }
}
