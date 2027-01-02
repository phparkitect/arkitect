<?php

declare(strict_types=1);

namespace Arkitect\Tests\OnDemand;

use Arkitect\OnDemand\OnDemandClassGraph;
use Arkitect\OnDemand\UnparsableDependency;
use Arkitect\Parser\ClassParser;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Resolve\Membership;
use Arkitect\Tests\FileSystem\InMemoryFileRepository;
use PHPUnit\Framework\TestCase;

/** What reading on demand adds. What any graph answers is in `Resolve\ClassGraphTest`. */
final class OnDemandClassGraphTest extends TestCase
{
    private const DEPENDENCIES = [
        'Acme\Base' => 'namespace Acme; abstract class Base extends Root { use Loud; }',
        'Acme\Root' => 'namespace Acme; class Root implements Contract {}',
        'Acme\Contract' => 'namespace Acme; interface Contract extends \Countable {}',
        'Acme\Loud' => 'namespace Acme; trait Loud { use Quiet; }',
        'Acme\Quiet' => 'namespace Acme; trait Quiet {}',
        'Acme\Orphan' => 'namespace Acme; class Orphan extends Missing {}',
        'Acme\Broken' => 'namespace Acme; class {{{ broken',
        'Acme\Renamed' => 'namespace Acme; class SomethingElse {}',
    ];

    private InMemoryDependencyIndex $index;

    public function test_a_project_class_is_followed_through_its_dependencies(): void
    {
        $graph = $this->graphOf('namespace App; class Handler extends \Acme\Base {}');

        self::assertSame(Membership::Yes, $graph->isA('App\Handler', 'Acme\Contract'));
        self::assertSame(Membership::Yes, $graph->isA('App\Handler', 'Countable'));
        self::assertSame(Membership::No, $graph->isA('App\Handler', 'Acme\Orphan'));
        self::assertSame(Membership::Yes, $graph->hasAncestor('App\Handler', 'Acme\Root'));
        self::assertSame(Membership::No, $graph->hasAncestor('App\Handler', 'Acme\Contract'));
        self::assertSame(Membership::Yes, $graph->usesTrait('App\Handler', 'Acme\Quiet'));
        self::assertSame(Membership::No, $graph->usesTrait('App\Handler', 'Acme\Root'));
    }

    public function test_a_question_can_start_from_a_dependency_no_project_class_inherits_from(): void
    {
        $graph = $this->graphOf('namespace App; class Handler {}');

        self::assertSame(Membership::Yes, $graph->isA('Acme\Base', 'Acme\Contract'));
        self::assertSame(Membership::No, $graph->isA('Acme\Contract', 'Acme\Base'));
        self::assertSame(Membership::Yes, $graph->hasAncestor('Acme\Base', 'Acme\Root'));
        self::assertSame(Membership::Yes, $graph->usesTrait('Acme\Base', 'Acme\Quiet'));
    }

    public function test_what_is_missing_behind_a_dependency_is_named(): void
    {
        $graph = $this->graphOf('namespace App; class Handler extends \Acme\Orphan implements \Acme\Contract {}');

        self::assertSame(['Acme\Missing'], $graph->findMissingAncestors('App\Handler'));
    }

    public function test_a_file_that_does_not_declare_the_name_leaves_it_unknown(): void
    {
        self::assertSame(Membership::Unknown, $this->graphOf()->isA('Acme\Renamed', 'Acme\Contract'));
    }

    public function test_a_name_is_looked_up_once_whatever_the_answer(): void
    {
        $graph = $this->graphOf('namespace App; class Handler extends \Acme\Orphan {}');

        $graph->isA('App\Handler', 'Acme\Contract');
        $graph->isA('App\Handler', 'Acme\Base');
        $graph->usesTrait('App\Handler', 'Acme\Loud');

        self::assertSame(['App\Handler', 'Acme\Orphan', 'Acme\Missing'], $this->index->lookedUp);
    }

    public function test_a_declaration_found_by_chance_does_not_hide_the_one_composer_points_to(): void
    {
        $graph = $this->graphOf('namespace App; class Handler {}', 'namespace Acme; if (false) { class Root {} }');

        self::assertSame(Membership::Yes, $graph->isA('Acme\Root', 'Acme\Contract'));
    }

    public function test_a_broken_dependency_matters_only_when_it_is_reached(): void
    {
        $graph = $this->graphOf();

        self::assertSame(Membership::Yes, $graph->isA('Acme\Base', 'Acme\Contract'));

        $this->expectException(UnparsableDependency::class);
        $this->expectExceptionMessage('vendor/Acme/Broken.php: Syntax error');

        $graph->isA('Acme\Broken', 'Acme\Contract');
    }

    private function graphOf(string ...$sources): OnDemandClassGraph
    {
        $version = TargetPhpVersion::create('8.1');
        $classes = [];

        foreach ($sources as $i => $source) {
            array_push($classes, ...(new ClassParser())->parse("<?php $source", "src/$i.php", $version)->classes);
        }

        $files = new InMemoryFileRepository();
        $paths = [];

        foreach (self::DEPENDENCIES as $fqcn => $source) {
            $paths[$fqcn] = 'vendor/'.strtr($fqcn, '\\', '/').'.php';
            $files = $files->withFile($paths[$fqcn], "<?php $source");
        }

        return new OnDemandClassGraph($classes, $this->index = new InMemoryDependencyIndex($paths), $files, $version);
    }
}
