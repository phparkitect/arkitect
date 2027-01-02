<?php

declare(strict_types=1);

namespace Arkitect\OnDemand;

use Arkitect\FileSystem\FileRepository;
use Arkitect\Parser\ClassParser;
use Arkitect\Parser\ParsedClass;
use Arkitect\Parser\ParsingError;
use Arkitect\Parser\TargetPhpVersion;
use Arkitect\Resolve\ClassGraph;
use Arkitect\Resolve\InternalClasses;
use Arkitect\Resolve\Membership;

/**
 * Knows the classes parsed up front, and reads a dependency the first time a
 * question reaches it. A name Composer cannot find may still be internal to
 * PHP: an internal class has no source to read, so the runtime answers for it.
 *
 * A name declared more than once has the parents and the traits of every
 * declaration read.
 */
final class OnDemandClassGraph implements ClassGraph
{
    /** @var array<string, array<string, true>> the names each class extends */
    private array $extended = [];

    /** @var array<string, array<string, true>> the names each class extends or implements */
    private array $parents = [];

    /** @var array<string, array<string, true>> the traits each class uses */
    private array $traits = [];

    /** @var array<string, true> the names already looked up, found or not */
    private array $settled = [];

    /** @var array<string, true> */
    private array $filesRead = [];

    private readonly ClassParser $parser;

    private readonly InternalClasses $internal;

    /** @param list<ParsedClass> $classes the ones parsed up front */
    public function __construct(
        array $classes,
        private readonly DependencyIndex $index,
        private readonly FileRepository $files,
        private readonly TargetPhpVersion $targetPhpVersion,
    ) {
        foreach ($classes as $class) {
            $this->add($class);
            $this->filesRead[$class->filePath] = true;
        }

        $this->parser = new ClassParser();
        $this->internal = new InternalClasses();
    }

    public function isA(string $fqcn, string $target): Membership
    {
        if ($fqcn === $target) {
            return Membership::Yes;
        }

        /** @psalm-suppress ArgumentTypeCoercion a target that no class answers to is a No, which is what is_a returns */
        return $this->follow($this->parents, $fqcn, $target, static fn (string $f, string $t) => is_a($f, $t, true));
    }

    /** A declared parent matches by name before it is looked for, so it answers Yes even if it is not found. */
    public function hasAncestor(string $fqcn, string $target): Membership
    {
        return $this->follow($this->extended, $fqcn, $target, self::extendsChainOf(...));
    }

    /** A parent leads to its traits without being one. No internal class uses a trait. */
    public function usesTrait(string $fqcn, string $trait): Membership
    {
        return $this->follow($this->traits, $fqcn, $trait, static fn () => false, $this->extended);
    }

    public function findMissingAncestors(string $fqcn): array
    {
        $seen = [$fqcn => true];
        $toVisit = [$fqcn];
        $missing = [];

        while (null !== $name = array_pop($toVisit)) {
            $this->settle($name);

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
     * it loads the class, so parsed source can contain one. The maps are taken
     * by reference because settling a name adds to them.
     *
     * @param array<string, array<string, true>> $matches     the names that answer Yes when one is the target
     * @param callable(string, string): bool     $reaches
     * @param array<string, array<string, true>> $passThrough the names followed without being an answer
     */
    private function follow(array &$matches, string $fqcn, string $target, callable $reaches, array &$passThrough = []): Membership
    {
        $seen = [$fqcn => true];
        $toVisit = [$fqcn];
        $anyUnknown = false;

        while (null !== $name = array_pop($toVisit)) {
            $this->settle($name);

            if (!isset($matches[$name])) {
                $result = $this->askTheRuntime($name, $target, $reaches);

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
     * A name already declared in a file that was read is looked up all the
     * same: Composer may point to another file, and every declaration counts.
     */
    private function settle(string $name): void
    {
        if (isset($this->settled[$name])) {
            return;
        }

        $this->settled[$name] = true;
        $path = $this->index->findFileOf($name);

        if (null === $path || isset($this->filesRead[$path])) {
            return;
        }

        $this->filesRead[$path] = true;

        try {
            $content = $this->files->read($path);
        } catch (\RuntimeException $e) {
            throw new UnparsableDependency(new ParsingError($path, $e->getMessage()));
        }

        $result = $this->parser->parse($content, $path, $this->targetPhpVersion);

        if ([] !== $result->errors) {
            throw new UnparsableDependency(...$result->errors);
        }

        foreach ($result->classes as $class) {
            $this->add($class);
        }
    }

    private function add(ParsedClass $class): void
    {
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

    /**
     * An internal class only inherits from internal ones, so a target that is
     * not internal is unreachable through it.
     *
     * @param callable(string, string): bool $reaches
     */
    private function askTheRuntime(string $fqcn, string $target, callable $reaches): Membership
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
