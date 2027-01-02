<?php

declare(strict_types=1);

namespace Arkitect\Cli;

/**
 * The first `phparkitect.php` of a project, with one rule that holds for
 * nearly every project. What is not known is filled in with an example.
 */
final class StarterConfig
{
    private const EXAMPLE_DIRECTORY = 'src';
    private const EXAMPLE_NAMESPACE = 'App\Tests\\';

    public function __construct(private readonly ComposerJson $composerJson)
    {
    }

    /** @return list<string> what to correct in the file, as it is written there */
    public function listExamples(): array
    {
        $examples = [];

        if ([] === $this->composerJson->listShippedDirectories()) {
            $examples[] = \sprintf('%s, the directory of the code you ship', self::quote(self::EXAMPLE_DIRECTORY));
        }

        if ([] === $this->composerJson->listDevelopmentNamespaces()) {
            $examples[] = \sprintf('%s, the namespace of the tests', self::quote(self::EXAMPLE_NAMESPACE));
        }

        return $examples;
    }

    public function toPhp(): string
    {
        $directories = $this->composerJson->listShippedDirectories() ?: [self::EXAMPLE_DIRECTORY];
        $namespaces = $this->composerJson->listDevelopmentNamespaces() ?: [self::EXAMPLE_NAMESPACE];

        $that = 1 === \count($directories)
            ? \sprintf('ResideInDirectory(%s)', self::quote($directories[0]))
            : \sprintf('ResideInOneOfTheseDirectories(%s)', self::formatList($directories));

        $andThat = implode('', \array_map(
            static fn (string $directory) => \sprintf("\n            ->andThat(new Selector\\NotResideInDirectory(%s))", self::quote($directory)),
            $this->composerJson->listDevelopmentDirectoriesAmongShipped()
        ));

        $forbidden = self::formatList($namespaces);

        return <<<PHP
            <?php

            declare(strict_types=1);

            use Arkitect\Config;
            use Arkitect\Evaluate\Constraint;
            use Arkitect\Evaluate\Rule;
            use Arkitect\Evaluate\Selector;

            return Config::create(__DIR__)
                ->add([
                    Rule::allClasses()
                        ->that(new Selector\\{$that}){$andThat}
                        ->should(new Constraint\NotDependOnTheseNamespaces({$forbidden}))
                        ->because('the code we ship cannot need the tests to run'),
                ]);

            PHP;
    }

    /** @param non-empty-list<string> $values one per line when there are more */
    private static function formatList(array $values): string
    {
        $quoted = \array_map(self::quote(...), $values);

        return 1 === \count($quoted)
            ? "[$quoted[0]]"
            : "[\n                ".implode(",\n                ", $quoted).",\n            ]";
    }

    /** A backslash needs doubling only before the closing quote. */
    private static function quote(string $value): string
    {
        return "'".(str_ends_with($value, '\\') ? $value.'\\' : $value)."'";
    }
}
