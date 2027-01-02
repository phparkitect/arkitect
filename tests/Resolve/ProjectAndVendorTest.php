<?php

declare(strict_types=1);

namespace Arkitect\Tests\Resolve;

use Arkitect\DirectoryPatterns;
use Arkitect\FileSystem\FilesystemFileRepository;
use Arkitect\OnDemand\ComposerDependencyIndex;
use Arkitect\OnDemand\OnDemandClassGraph;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Resolve\Membership;
use Arkitect\Tests\ParsedClassFixture;
use PHPUnit\Framework\TestCase;

/**
 * The one test that crosses from a project class into a real dependency, as
 * Composer installed it: nikic/php-parser.
 */
final class ProjectAndVendorTest extends TestCase
{
    public function test_a_project_class_resolves_against_a_real_vendor_ancestor_chain(): void
    {
        $root = \dirname(__DIR__, 2);
        $classGraph = new OnDemandClassGraph(
            [ParsedClassFixture::create('App\MyVisitor', extends: ['PhpParser\NodeVisitorAbstract'])],
            new ComposerDependencyIndex($root, new DirectoryPatterns('vendor')),
            new FilesystemFileRepository($root),
            TargetPhpVersion::create('8.5')
        );

        // NodeVisitorAbstract implements NodeVisitor inside php-parser
        self::assertSame(Membership::Yes, $classGraph->isA('App\MyVisitor', 'PhpParser\NodeVisitor'));
        self::assertSame(Membership::No, $classGraph->isA('App\MyVisitor', 'PhpParser\Node'));
    }
}
