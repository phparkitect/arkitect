<?php

declare(strict_types=1);

namespace Arkitect\Resolve;

use Arkitect\Parser\ParsedClass;

/**
 * Answers from the parsed set alone, except for one thing it cannot: a name
 * missing from that set may be internal, and an internal class has no
 * source to parse. That is the only reach for the runtime, and keeping it in
 * an implementation is why the questions live in an interface.
 *
 * A name declared more than once has the parents and the traits of every
 * declaration, so the order they were read in changes nothing.
 */
final class ParsedClassGraph implements ClassGraph
{
    /** @var array<string, array<string, true>> the names each class extends */
    private array $extended = [];

    /** @var array<string, array<string, true>> the names each class extends or implements */
    private array $parents = [];

    /** @var array<string, array<string, true>> the traits each class uses */
    private array $traits = [];

    private readonly InternalClasses $internal;

    public function __construct(ParsedClass ...$classes)
    {
        foreach ($classes as $class) {
            $this->extended[$class->fqcn] ??= [];
            $this->parents[$class->fqcn] ??= [];
            $this->traits[$class->fqcn] ??= [];

            foreach ($class->extends as $parent) {
                $this->extended[$class->fqcn][$parent->name] = true;
                $this->parents[$class->fqcn][$parent->name] = true;
            }

            foreach ($class->implements as $parent) {
                $this->parents[$class->fqcn][$parent->name] = true;
            }

            foreach ($class->traits as $trait) {
                $this->traits[$class->fqcn][$trait->name] = true;
            }
        }

        $this->internal = new InternalClasses();
    }

    public function isA(string $fqcn, string $target): Membership
    {
        if ($fqcn === $target) {
            return Membership::Yes;
        }

        /** @psalm-suppress ArgumentTypeCoercion a target that no class answers to is a No, which is what is_a returns */
        return $this->follow($this->parents, [], $fqcn, $target, static fn (string $f, string $t) => is_a($f, $t, true));
    }

    /**
     * Follows the `extends` chain only, and is not reflexive: a class is a
     * subtype of itself but does not extend itself. A declared parent
     * matches by name before the walk continues into it, so extending a
     * class that was never parsed still answers Yes.
     */
    public function hasAncestor(string $fqcn, string $target): Membership
    {
        return $this->follow($this->extended, [], $fqcn, $target, self::extendsChainOf(...));
    }

    /** A parent leads to its traits without being one. No internal class uses a trait. */
    public function usesTrait(string $fqcn, string $trait): Membership
    {
        return $this->follow($this->traits, $this->extended, $fqcn, $trait, static fn () => false);
    }

    public function findMissingAncestors(string $fqcn): array
    {
        $seen = [$fqcn => true];
        $toVisit = [$fqcn];
        $missing = [];

        while (null !== $name = array_pop($toVisit)) {
            if (!isset($this->parents[$name])) {
                if ($name !== $fqcn && !$this->internal->contains($name)) {
                    $missing[] = $name;
                }

                continue;
            }

            foreach (array_diff_key($this->parents[$name] + $this->traits[$name], $seen) as $next => $_) {
                $seen[$next] = true;
                $toVisit[] = $next;
            }
        }

        sort($missing);

        return $missing;
    }

    /**
     * Visits each name once: PHP refuses an inheritance cycle, but only when
     * it loads the class, so parsed source can contain one.
     *
     * @param array<string, array<string, true>> $matches     the names that answer Yes when one is the target
     * @param array<string, array<string, true>> $passThrough the names followed without being an answer
     * @param callable(string, string): bool     $reaches
     */
    private function follow(array $matches, array $passThrough, string $fqcn, string $target, callable $reaches): Membership
    {
        $seen = [$fqcn => true];
        $toVisit = [$fqcn];
        $anyUnknown = false;

        while (null !== $name = array_pop($toVisit)) {
            if (!isset($matches[$name])) {
                $result = $this->outsideTheParsedSet($name, $target, $reaches);

                if (Membership::Yes === $result) {
                    return Membership::Yes;
                }

                $anyUnknown = $anyUnknown || Membership::Unknown === $result;

                continue;
            }

            if (isset($matches[$name][$target])) {
                return Membership::Yes;
            }

            foreach (array_diff_key($matches[$name] + ($passThrough[$name] ?? []), $seen) as $next => $_) {
                $seen[$next] = true;
                $toVisit[] = $next;
            }
        }

        return $anyUnknown ? Membership::Unknown : Membership::No;
    }

    /**
     * A name the parsed set doesn't contain. Internal classes are never in
     * it and never can be — they have no PHP source — so treating them as
     * Unknown would make every descendant of an exception unanswerable.
     * They resolve instead: an internal class only ever inherits from other
     * internal classes, since no extension can name a user-defined type, so
     * a user-defined target is unreachable through one. An internal target
     * is a question the runtime can answer, and it is the same answer on
     * every machine that loaded the same extensions.
     *
     * Anything else is genuinely unknown: it has source somewhere, and that
     * source wasn't in what we parsed.
     *
     * @param callable(string, string): bool $reaches
     */
    private function outsideTheParsedSet(string $fqcn, string $target, callable $reaches): Membership
    {
        if (!$this->internal->contains($fqcn)) {
            return Membership::Unknown;
        }

        if (!$this->internal->contains($target)) {
            return Membership::No;
        }

        return $reaches($fqcn, $target) ? Membership::Yes : Membership::No;
    }

    /** Whether $target is in $fqcn's `extends` chain, interfaces excluded. */
    private static function extendsChainOf(string $fqcn, string $target): bool
    {
        $ancestors = class_parents($fqcn) ?: [];

        if ([] === $ancestors && interface_exists($fqcn, false)) {
            // an interface's `extends` is what class_implements reports
            $ancestors = class_implements($fqcn) ?: [];
        }

        return isset($ancestors[$target]);
    }
}
