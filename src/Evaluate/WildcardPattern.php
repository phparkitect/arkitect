<?php

declare(strict_types=1);

namespace Arkitect\Evaluate;

/**
 * The grammar shared by NamePattern and NamespacePattern. `*` stands for part
 * of one segment and never crosses a separator; `**`, written as a whole
 * segment, stands for any number of segments, none included. Nothing else is
 * a wildcard, and a regex is rejected at construction rather than halfway
 * through a run.
 */
final class WildcardPattern
{
    private const ALLOWED = '/^([a-zA-Z0-9_\x80-\xff]|\\\\|\*)+$/';

    private readonly string $value;

    private readonly string $regex;

    public function __construct(string $value)
    {
        // a pattern can't be an Fqcn — it has wildcards — but it is written
        // against names that carry no separator at either end, so the same
        // normalization applies or `\App\Domain\` would match nothing at all
        $name = rtrim($value, '\\');
        $this->value = str_starts_with($name, '\\') ? substr($name, 1) : $name;

        if (1 !== preg_match(self::ALLOWED, $this->value)) {
            throw new \InvalidArgumentException(\sprintf("'%s': names are written with letters, digits, _ \\ and the wildcards * and **, as in App\\*\\Domain.", $value));
        }

        $segments = explode('\\', $this->value);

        foreach ($segments as $segment) {
            if ('**' !== $segment && str_contains($segment, '**')) {
                throw new \InvalidArgumentException(\sprintf("'%s': ** stands for whole segments, as in App\\**\\Domain.", $value));
            }
        }

        $this->regex = implode('', \array_map(self::segmentRegex(...), $segments));
    }

    public function matches(string $name): bool
    {
        return 1 === preg_match('/^'.$this->regex.'$/', self::separated($name));
    }

    /** Whether the pattern matches the name or its leading segments. */
    public function matchesStartOf(string $name): bool
    {
        return 1 === preg_match('/^'.$this->regex.'(\\\\.*)?$/', self::separated($name));
    }

    public function toString(): string
    {
        return $this->value;
    }

    /**
     * Every segment carries the separator in front of it, and so does the
     * name it is matched against: that is what lets `**` stand for no
     * segments at all without leaving a separator behind.
     */
    private static function segmentRegex(string $segment): string
    {
        if ('**' === $segment) {
            return '(\\\\[^\\\\]+)*';
        }

        return '\\\\'.str_replace('\*', '[^\\\\]*', preg_quote($segment, '/'));
    }

    private static function separated(string $name): string
    {
        return '' === $name ? '' : '\\'.$name;
    }
}
