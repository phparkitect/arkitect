<?php

declare(strict_types=1);

namespace Arkitect\Resolve;

/**
 * The questions rules ask about types. Separate from how they are answered:
 * the parsed set is one way, and the only one today.
 */
interface ClassGraph
{
    public function isA(string $fqcn, string $target): Membership;

    /** Follows the `extends` chain only, and is not reflexive. */
    public function hasAncestor(string $fqcn, string $target): Membership;

    /** Counts the traits of its ancestors and those used by other traits, and is not reflexive. */
    public function usesTrait(string $fqcn, string $trait): Membership;

    /**
     * What an Unknown about $fqcn is missing: every name it inherits from or
     * uses as a trait, at any distance, that was not found.
     *
     * @return list<string>
     */
    public function findMissingAncestors(string $fqcn): array;
}
