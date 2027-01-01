<?php

declare(strict_types=1);

namespace Arkitect\Tests\Cli;

use Arkitect\Cli\Console;
use PHPUnit\Framework\TestCase;

/**
 * In a real directory, which has to be the current one: that is where `init`
 * writes, and what it writes is checked by running it.
 */
final class InitTest extends TestCase
{
    private const COMPOSER_JSON = '{"autoload": {"psr-4": {"App\\\\": "app/"}}, "autoload-dev": {"psr-4": {"Tests\\\\": "tests/"}}}';

    private string $root;

    private string $previousDirectory;

    protected function setUp(): void
    {
        $this->previousDirectory = (string) getcwd();
        $this->root = sys_get_temp_dir().'/arkitect-init-'.bin2hex(random_bytes(6));

        mkdir($this->root.'/app', 0o777, true);
        mkdir($this->root.'/tests');
        chdir($this->root);
    }

    protected function tearDown(): void
    {
        chdir($this->previousDirectory);

        foreach (glob($this->root.'/{*,*/*}.{php,json}', \GLOB_BRACE) ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->root.'/app');
        rmdir($this->root.'/tests');
        rmdir($this->root);
    }

    public function test_the_first_check_passes_and_then_finds_shipped_code_that_needs_a_test(): void
    {
        file_put_contents('composer.json', self::COMPOSER_JSON);
        file_put_contents('app/Order.php', "<?php\nnamespace App;\nclass Order {}\n");
        file_put_contents('tests/OrderTest.php', "<?php\nnamespace Tests;\nclass OrderTest { public \\App\\Order \$order; }\n");

        self::assertSame(
            [0, "created phparkitect.php\n\nto check the project, run `bin/arkitect check`\n", ''],
            $this->arkitect('init')
        );
        self::assertSame([0, "✓ 2 classes, 1 rule, no violations\n", ''], $this->arkitect('check'));

        file_put_contents('app/Order.php', "<?php\nnamespace App;\nclass Order { public \\Tests\\OrderTest \$test; }\n");

        [$code, $out] = $this->arkitect('check');

        self::assertSame(1, $code);
        self::assertStringContainsString('app/Order.php:3  depends on Tests\OrderTest', $out);
    }

    /** @dataProvider provideUnhelpfulComposerJson */
    public function test_what_it_could_not_know_is_listed(?string $composerJson, string $problem): void
    {
        if (null !== $composerJson) {
            file_put_contents('composer.json', $composerJson);
        }

        [$code, $out] = $this->arkitect('init');

        self::assertSame(0, $code);
        self::assertFileExists('phparkitect.php');
        self::assertStringContainsString(
            $problem.", so correct these examples in it:\n"
            ."  'src', the directory of the code you ship\n"
            ."  'App\\Tests\\\\', the namespace of the tests\n",
            $out
        );
    }

    /** @return iterable<string, array{string|null, string}> */
    public static function provideUnhelpfulComposerJson(): iterable
    {
        yield 'missing' => [null, 'there is no composer.json here'];
        yield 'invalid' => ['{"autoload": ', 'composer.json cannot be read as JSON'];
        yield 'silent' => ['{}', 'composer.json does not tell the code you ship from the tests'];
    }

    public function test_an_existing_config_is_left_alone(): void
    {
        file_put_contents('phparkitect.php', 'mine');

        self::assertSame([0, "phparkitect.php already exists, and was left as it is\n", ''], $this->arkitect('init'));
        self::assertStringEqualsFile('phparkitect.php', 'mine');
    }

    public function test_a_file_that_cannot_be_written_is_a_misuse(): void
    {
        // refused to root too, unlike a directory without permissions
        symlink('nowhere/phparkitect.php', 'phparkitect.php');

        try {
            [$code, $out, $err] = $this->arkitect('init');
        } finally {
            unlink('phparkitect.php');
        }

        self::assertSame(2, $code);
        self::assertSame('', $out);
        self::assertSame(\sprintf("Could not write phparkitect.php in \"%s\".\n", $this->root), $err);
    }

    public function test_an_option_it_would_ignore_is_refused(): void
    {
        [$code, , $err] = $this->arkitect('init', '--config=arch.php');

        self::assertSame(2, $code);
        self::assertStringContainsString('"init" takes no options', $err);
        self::assertFileDoesNotExist('phparkitect.php');
    }

    /** @return array{int, string, string} */
    private function arkitect(string ...$arguments): array
    {
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');

        $code = (new Console())->run(['bin/arkitect', ...$arguments], $out, $err);

        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }
}
