# No console library

## Context

Arkitect is installed next to the project it checks, so each of its dependencies
can conflict with the project's own. Its command line is three commands and a few
options.

## Decision

Arkitect reads its arguments itself. Its only production dependency is
`nikic/php-parser`.

Each option has one spelling, and an unknown option is an error.

## Rejected alternatives

**`symfony/console`.** It is a dependency in exchange for a few dozen lines.

**`getopt()`.** It stops at the first argument that is not an option, so
`arkitect check --config=x` would ignore `--config` without saying so.

**Ignoring unknown options.** A mistyped `--skpi-baseline` would run something other
than what was asked.

## Consequences

- Conveniences such as shell completion would have to be written by hand.
