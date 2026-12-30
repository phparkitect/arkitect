# No console library

## Context

The command line is three commands and a few options, and arkitect has a single
production dependency, `nikic/php-parser`.

## Decision

Arkitect reads its arguments itself, and keeps that single dependency.

Each option has one spelling, and an unknown option is an error. So is a second
command, and an option given twice.

## Rejected alternatives

**`symfony/console`.** It would be a second dependency, to save a few dozen lines.

**`getopt()`.** It stops at the first argument that is not an option, so
`arkitect check --config=x` would ignore `--config` without saying so.

**Ignoring unknown options.** A mistyped `--skpi-baseline` would run something other
than what was asked.

**Letting the last command win.** `arkitect check prune-baseline` would rewrite the
baseline of someone who asked for a check. The last of two `--config` would do
the same with the config.
