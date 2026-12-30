# Code is grouped by component

## Context

The code that decides has to stay apart from what touches the outside: the library
that parses PHP, the disk, the terminal.

## Decision

The directories in `src/` are the components: `Parser`, `Resolve`, `Evaluate`,
`Report` and so on. The boundaries between them are rules in `phparkitect.php`,
checked by `make run`.

An interface is added when there is a reason for that one. `FileRepository` makes
parsing testable without a disk, `ProjectParser` is where a cache can go.

## Rejected alternatives

**`Domain/` and `Infrastructure/` directories.** They would be a second way of
organising the same tree, with every name one level deeper. And a directory only
documents a boundary, while a rule checks it.

**An interface for the command line.** It would sit between the commands and the
only code that calls them.

## Consequences

- A new component needs its boundary added to `phparkitect.php`.
