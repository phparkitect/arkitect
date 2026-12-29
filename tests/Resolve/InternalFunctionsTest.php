<?php

declare(strict_types=1);

namespace Arkitect\Tests\Resolve;

use Arkitect\Resolve\InternalFunctions;
use PHPUnit\Framework\TestCase;

final class InternalFunctionsTest extends TestCase
{
    public function test_a_function_compiled_into_php_is_internal(): void
    {
        self::assertTrue((new InternalFunctions())->contains('strlen'));
    }

    public function test_a_function_from_an_extension_is_internal_as_well(): void
    {
        self::assertTrue((new InternalFunctions())->contains('json_encode'));
    }

    public function test_a_loaded_function_written_in_php_is_not_internal(): void
    {
        self::assertTrue(\function_exists('trigger_deprecation'));
        self::assertFalse((new InternalFunctions())->contains('trigger_deprecation'));
    }

    public function test_a_function_this_process_does_not_have_is_not_internal(): void
    {
        self::assertFalse((new InternalFunctions())->contains('App\Domain\never_loaded'));
    }
}
