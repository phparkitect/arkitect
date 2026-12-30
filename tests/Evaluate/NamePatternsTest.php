<?php

declare(strict_types=1);

namespace Arkitect\Tests\Evaluate;

use Arkitect\Evaluate\NamePatterns;
use PHPUnit\Framework\TestCase;

final class NamePatternsTest extends TestCase
{
    public function test_a_name_written_in_any_of_the_patterns_matches(): void
    {
        $patterns = new NamePatterns('App\Clock', 'App\Legacy\*');

        self::assertTrue($patterns->matches('App\Clock'));
        self::assertTrue($patterns->matches('App\Legacy\Order'));
        self::assertFalse($patterns->matches('App\Order'));
    }

    public function test_no_patterns_match_nothing(): void
    {
        self::assertFalse((new NamePatterns())->matches('App\Clock'));
    }
}
