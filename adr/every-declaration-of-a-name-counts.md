# Every declaration of a name counts

## Context

A class name can be declared more than once in what arkitect reads. Often it is on
purpose: a polyfill, or two branches of an `if` that depend on the PHP version or
on an installed library. The source does not say which one PHP would load.

## Decision

A name declared more than once has the parents and the traits of all its
declarations, so the order files are read in changes no answer.

The run stops, listing every declaration, only when the name is in several files
and at least one belongs to the project. That is usually a copied file nobody
renamed. Duplicates among dependencies are not the reader's to fix, and several
declarations in the same file are deliberate.

## Rejected alternatives

**Taking the first or the last.** PHPStan and Psalm take the first branch, Deptrac
the last, and none of them says so. The answer would depend on an order nobody
chose.

**Stopping at every duplicate.** It was tried: a polyfill anywhere under `vendor/`
was enough to make a project impossible to check, arkitect included.

## Consequences

- "Must implement C" passes when only one of the declarations does.
- Two versions of a library, from a composer project nested in another, are merged
  although they are not alternatives.
- A project that keeps two such files on purpose names their directory in
  `withDependencies()`, or in `withoutScanning()` when nothing needs to resolve
  through them.
