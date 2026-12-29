<?php

declare(strict_types=1);

namespace Arkitect\Parser;

/**
 * Everything a single class-like declaration says about itself. Nothing
 * here is resolved against other files and nothing here calls into the
 * PHP runtime — see ARCHITECTURE.md, stage 1.
 */
final class ParsedClass
{
    /**
     * @param TypeReferences $extends      direct parents (interfaces may have more than one)
     * @param Dependencies   $dependencies every type name referenced and function called anywhere in
     *                                     the declaration (includes extends/implements/traits/attributes
     *                                     too) — unfiltered, nothing internal to PHP excluded
     * @param list<string>   $docBlocks    raw text, unparsed
     */
    public readonly string $fqcn;

    /** Kept so the derived accessors don't re-validate the name on every call. */
    private readonly Fqcn $name;

    public function __construct(
        string $fqcn,
        public readonly int $line,
        public readonly string $filePath,
        public readonly ClassKind $kind,
        public readonly TypeReferences $extends,
        public readonly TypeReferences $implements,
        public readonly TypeReferences $traits,
        public readonly Dependencies $dependencies,
        public readonly TypeReferences $attributes,
        public readonly array $docBlocks,
        public readonly bool $isFinal,
        public readonly bool $isReadonly,
        public readonly bool $isAbstract,
    ) {
        // the string ClassGraph indexes on, so it gets the same rule and the
        // same normalization every other name in the codebase gets
        $this->name = new Fqcn($fqcn);
        $this->fqcn = $this->name->toString();

        // php-parser answers -1 for a node with no position, and this line is
        // the fallback every structural violation is reported at
        if ($line < 1) {
            throw new \InvalidArgumentException(\sprintf('%s was given line %d: every class is declared somewhere.', $this->fqcn, $line));
        }

        if ('' === $filePath) {
            throw new \InvalidArgumentException(\sprintf('%s was given no file path: every violation reports one.', $this->fqcn));
        }
    }

    public function resolveFunctionsAmong(DeclaredFunctions $declared): self
    {
        return new self(
            fqcn: $this->fqcn,
            line: $this->line,
            filePath: $this->filePath,
            kind: $this->kind,
            extends: $this->extends,
            implements: $this->implements,
            traits: $this->traits,
            dependencies: $this->dependencies->resolveAmong($declared),
            attributes: $this->attributes,
            docBlocks: $this->docBlocks,
            isFinal: $this->isFinal,
            isReadonly: $this->isReadonly,
            isAbstract: $this->isAbstract,
        );
    }

    /** The declared name without its namespace. */
    public function shortName(): string
    {
        return $this->name->shortName();
    }

    /** Empty for a class declared in the global namespace. */
    public function namespaceName(): string
    {
        return $this->name->namespaceName();
    }
}
