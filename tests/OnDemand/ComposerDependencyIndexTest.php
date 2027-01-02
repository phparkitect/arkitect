<?php

declare(strict_types=1);

namespace Arkitect\Tests\OnDemand;

use Arkitect\DirectoryPatterns;
use Arkitect\OnDemand\ComposerDependencyIndex;
use PHPUnit\Framework\TestCase;

final class ComposerDependencyIndexTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/arkitect-index-'.bin2hex(random_bytes(6));

        foreach ([
            'src/Order.php',
            'vendor/acme/mapped/Anywhere.php',
            'vendor/acme/psr4/src/Deep/Thing.php',
            'vendor/acme/psr4/extra/Deep/Other.php',
            'vendor/acme/psr0/lib/Old/Style/Name.php',
            'vendor/acme/functions.php',
        ] as $path) {
            $this->write($path, '<?php throw new \Exception("nothing here may be loaded");');
        }

        $this->write('vendor/composer/autoload_classmap.php', $this->composerArray(
            "'Acme\\\\Mapped' => \$vendorDir . '/acme/mapped/Anywhere.php', 'Acme\\\\Deleted' => \$vendorDir . '/acme/Deleted.php', 'App\\\\Mapped' => \$baseDir . '/src/Order.php'"
        ));
        $this->write('vendor/composer/autoload_psr4.php', $this->composerArray(
            "'App\\\\' => array(\$baseDir . '/src'), 'Acme\\\\' => array(\$vendorDir . '/acme/psr4/src', \$vendorDir . '/acme/psr4/extra')"
        ));
        $this->write('vendor/composer/autoload_namespaces.php', $this->composerArray("'Old_' => array(\$vendorDir . '/acme/psr0/lib')"));
        $this->write('vendor/composer/autoload_files.php', $this->composerArray(
            "'a1' => \$vendorDir . '/acme/functions.php', 'b2' => \$baseDir . '/src/Order.php'"
        ));
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->root);
    }

    public function test_a_class_is_found_by_every_rule_composer_has(): void
    {
        $index = new ComposerDependencyIndex($this->root, new DirectoryPatterns('vendor'));

        self::assertSame('vendor/acme/mapped/Anywhere.php', $index->findFileOf('Acme\Mapped'));
        self::assertSame('vendor/acme/psr4/src/Deep/Thing.php', $index->findFileOf('Acme\Deep\Thing'));
        self::assertSame('vendor/acme/psr4/extra/Deep/Other.php', $index->findFileOf('Acme\Deep\Other'));
        self::assertSame('vendor/acme/psr0/lib/Old/Style/Name.php', $index->findFileOf('Old_Style_Name'));
    }

    public function test_a_class_that_is_not_there_is_not_found(): void
    {
        $index = new ComposerDependencyIndex($this->root, new DirectoryPatterns('vendor'));

        self::assertNull($index->findFileOf('Acme\Deleted'));
        self::assertNull($index->findFileOf('Acme\Nowhere'));
    }

    public function test_the_project_is_not_a_dependency(): void
    {
        $index = new ComposerDependencyIndex($this->root, new DirectoryPatterns('vendor'));

        self::assertNull($index->findFileOf('App\Order'));
        self::assertNull($index->findFileOf('App\Mapped'));
        self::assertSame(['vendor/acme/functions.php'], $index->filesWithFunctions());
    }

    public function test_a_directory_left_out_of_the_run_is_not_read(): void
    {
        $index = new ComposerDependencyIndex($this->root, new DirectoryPatterns('vendor'), new DirectoryPatterns('vendor/acme/psr4'));

        self::assertNull($index->findFileOf('Acme\Deep\Thing'));
        self::assertNotNull($index->findFileOf('Acme\Mapped'));
    }

    public function test_a_project_without_composer_has_no_dependencies_to_find(): void
    {
        $index = new ComposerDependencyIndex($this->root.'/src', new DirectoryPatterns('vendor'));

        self::assertNull($index->findFileOf('Acme\Mapped'));
        self::assertSame([], $index->filesWithFunctions());
    }

    public function test_the_projects_autoloader_is_never_registered(): void
    {
        $before = spl_autoload_functions();

        (new ComposerDependencyIndex($this->root, new DirectoryPatterns('vendor')))->findFileOf('Acme\Mapped');

        self::assertSame($before, spl_autoload_functions());
        self::assertFalse(class_exists('Acme\Mapped'));
    }

    private function composerArray(string $entries): string
    {
        return "<?php\n\$vendorDir = dirname(__DIR__);\n\$baseDir = dirname(\$vendorDir);\nreturn array($entries);\n";
    }

    private function write(string $path, string $content): void
    {
        $file = $this->root.'/'.$path;

        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0o777, true);
        }

        file_put_contents($file, $content);
    }
}
