<?php

declare(strict_types=1);

namespace Arkitect\Cli;

/**
 * What the user typed, in the one form accepted: a command, then
 * `--flag` or `--option=value`.
 *
 * One spelling rather than four synonyms, and an unknown option is an
 * error — a mistyped flag that is silently ignored is a run that did
 * something other than what was asked.
 */
final class Arguments
{
    public const COMMANDS = ['init', 'check', 'generate-baseline', 'prune-baseline'];

    private const OPTIONS = ['config' => true, 'format' => true, 'skip-baseline' => false, 'help' => false, 'version' => false];

    /** @param array<string, string|true> $options */
    private function __construct(
        public readonly string $command,
        public readonly array $options,
    ) {
    }

    /**
     * @param list<string> $argv including the script name, as PHP provides it
     *
     * @throws \InvalidArgumentException on anything it cannot make sense of
     */
    public static function fromArgv(array $argv): self
    {
        $arguments = \array_slice($argv, 1);
        $command = null;
        $options = [];

        foreach ($arguments as $argument) {
            if (!str_starts_with($argument, '--')) {
                if (str_starts_with($argument, '-')) {
                    throw new \InvalidArgumentException(\sprintf('"%s": options start with two dashes, like --help.', $argument));
                }

                if (!\in_array($argument, self::COMMANDS, true)) {
                    throw new \InvalidArgumentException(\sprintf('Unknown command "%s". Expected one of: %s.', $argument, implode(', ', self::COMMANDS)));
                }

                if (null !== $command) {
                    throw new \InvalidArgumentException(\sprintf('Two commands given, "%s" and "%s": give only one.', $command, $argument));
                }

                $command = $argument;

                continue;
            }

            $parts = explode('=', substr($argument, 2), 2);
            $name = $parts[0];
            $value = $parts[1] ?? null;

            if (!\array_key_exists($name, self::OPTIONS)) {
                throw new \InvalidArgumentException(\sprintf('"%s": the options are %s.', $argument, implode(', ', self::spelledOptions())));
            }

            if (self::OPTIONS[$name] && (null === $value || '' === $value)) {
                throw new \InvalidArgumentException(\sprintf('Option "--%s" needs a value: --%s=…', $name, $name));
            }

            if (!self::OPTIONS[$name] && null !== $value) {
                throw new \InvalidArgumentException(\sprintf('Option "--%s" takes no value.', $name));
            }

            if (\array_key_exists($name, $options)) {
                throw new \InvalidArgumentException(\sprintf('Option "--%s" given twice: give it once.', $name));
            }

            $options[$name] = $value ?? true;
        }

        if ('init' === $command && [] !== array_diff(array_keys($options), ['help', 'version'])) {
            throw new \InvalidArgumentException('"init" takes no options: it writes phparkitect.php in the current directory.');
        }

        return new self($command ?? 'check', $options);
    }

    public function has(string $option): bool
    {
        return \array_key_exists($option, $this->options);
    }

    public function value(string $option, string $default): string
    {
        $value = $this->options[$option] ?? $default;

        return true === $value ? $default : $value;
    }

    /** @return list<string> */
    private static function spelledOptions(): array
    {
        return \array_map(
            static fn (string $name, bool $takesValue) => $takesValue ? "--$name=…" : "--$name",
            array_keys(self::OPTIONS),
            self::OPTIONS,
        );
    }
}
