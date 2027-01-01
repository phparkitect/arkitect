<?php

declare(strict_types=1);

namespace Arkitect\Tests\Cli;

use Arkitect\Cli\InstalledVersion;
use PHPUnit\Framework\TestCase;

final class InstalledVersionTest extends TestCase
{
    private const COMMIT = '835b6a03f2c5cecaebded69cdf7c2c236bc2dd42';

    public function test_a_release_is_its_number(): void
    {
        self::assertSame('2.0.0', (new InstalledVersion('2.0.0', self::COMMIT))->toString());
    }

    public function test_a_branch_comes_with_its_commit(): void
    {
        self::assertSame('dev-main (835b6a03)', (new InstalledVersion('dev-main', self::COMMIT))->toString());
        self::assertSame('2.x-dev (835b6a03)', (new InstalledVersion('2.x-dev', self::COMMIT))->toString());
    }

    public function test_a_branch_whose_commit_is_unknown_is_its_name(): void
    {
        self::assertSame('dev-main', (new InstalledVersion('dev-main', null))->toString());
    }

    public function test_arkitect_run_from_its_own_source_has_none(): void
    {
        self::assertNull(InstalledVersion::find());
    }
}
