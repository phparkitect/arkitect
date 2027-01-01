# Configs pass lists as arrays

## Context

In 1.x some rules take several values as an array and others as separate arguments,
and there is no way to guess which.

## Decision

In what a user writes in a config, a list is an array:
`new ResideInOneOfTheseNamespaces(['App\Domain\\', 'App\Application\\'])`.

Inside arkitect, collections take separate typed arguments instead, so that PHP
checks the type of each element.

## Rejected alternatives

**Separate arguments.** They have to come last, so a second parameter could never
be added without breaking configs.

## Consequences

- PHP ignores an argument the constructor does not declare, so each constructor
  that takes a list rejects it: otherwise a second list would look checked.
- `withDependencies()` and `withoutScanning()` still take separate arguments, and
  have to change before 2.0 (#736). Whether `except()` changes too is not decided.
