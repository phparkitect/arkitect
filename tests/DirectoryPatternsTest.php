<?php

declare(strict_types=1);

namespace Arkitect\Tests;

use Arkitect\DirectoryPatterns;
use PHPUnit\Framework\TestCase;

final class DirectoryPatternsTest extends TestCase
{
    public function test_a_file_in_any_of_the_directories_is_contained(): void
    {
        $directories = new DirectoryPatterns('vendor', 'build/generated');

        self::assertTrue($directories->contains('vendor/acme/Base.php'));
        self::assertTrue($directories->contains('build/generated/Proxy.php'));
        self::assertFalse($directories->contains('src/Order.php'));
    }

    public function test_no_directories_contain_nothing(): void
    {
        self::assertFalse((new DirectoryPatterns())->contains('vendor/acme/lib/Base.php'));
    }

    /**
     * The exclusion is a directory, not a prefix: a project of its own named
     * vendorish/ is the author's code.
     */
    public function test_a_directory_merely_starting_with_the_name_is_another_one(): void
    {
        self::assertFalse((new DirectoryPatterns('vendor'))->contains('vendorish/A.php'));
    }

    /**
     * A pattern is anchored at the root, which is what makes a monorepo's
     * per-package vendor/ a declaration someone has to make.
     */
    public function test_a_nested_directory_of_the_same_name_has_to_be_declared(): void
    {
        $nested = 'packages/billing/vendor/acme/Dep.php';

        self::assertFalse((new DirectoryPatterns('vendor'))->contains($nested));
        self::assertTrue((new DirectoryPatterns('packages/*/vendor'))->contains($nested));
        self::assertFalse((new DirectoryPatterns('packages/*/vendor'))->contains('packages/billing/src/Invoice.php'));
    }
}
