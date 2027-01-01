<?php

declare(strict_types=1);

namespace Arkitect\Cli;

use Composer\InstalledVersions;

/**
 * The version Composer installed, with the commit when it is a branch: a
 * branch name alone does not say which code it was.
 */
final class InstalledVersion
{
    private const PACKAGE = 'phparkitect/phparkitect';

    public function __construct(
        private readonly string $version,
        private readonly ?string $commit,
    ) {
    }

    /**
     * Null when arkitect runs from its own source. Composer has a version for
     * that too, but guesses it from the branches, and only when it is run.
     */
    public static function find(): ?self
    {
        if (!InstalledVersions::isInstalled(self::PACKAGE) || self::PACKAGE === InstalledVersions::getRootPackage()['name']) {
            return null;
        }

        $version = InstalledVersions::getPrettyVersion(self::PACKAGE);

        return null === $version ? null : new self($version, InstalledVersions::getReference(self::PACKAGE));
    }

    public function toString(): string
    {
        $isBranch = str_starts_with($this->version, 'dev-') || str_ends_with($this->version, '-dev');

        return $isBranch && null !== $this->commit
            ? \sprintf('%s (%s)', $this->version, substr($this->commit, 0, 8))
            : $this->version;
    }
}
