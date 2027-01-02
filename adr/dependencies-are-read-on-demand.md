# Dependencies are read on demand

## Context

A rule about inheritance has to follow a project class into the dependencies. Few
of their files are ever needed: on Sylius, 9 rules reach 1,033 files of 22,281.
Parsing all of them takes 23 seconds and 140 MB, reading those takes 5 and 38.

## Decision

The project's own files are parsed before any rule is checked. A dependency is
parsed the first time a question reaches it, whether or not a class of the project
inherits from it.

Arkitect finds the classes Composer finds. The file of a class comes from the
arrays Composer writes in `vendor/composer/`, looked up in Composer's own order.
Its autoloader is never registered, and nothing it points to is run.

## Rejected alternatives

**Parsing every dependency.** It answers about more names, nearly all of them
internal to a package: its tests, and the libraries it bundles.

**Collecting the ancestors of the project's classes first.** A custom constraint
can ask about any name, such as a dependency no class inherits from.

**Scanning `vendor/` for the names Composer does not find.** There would be two ways
of finding a class, and nothing would say which one gave the answer.

## Consequences

- A package with its own autoloader, such as PHP_CodeSniffer or Rector, is not found.
  Its classes have to be listed under `"autoload-dev"`, `"classmap"` in the
  project's `composer.json`.
- Only `vendor/` at the root is looked into. A dependency in another directory given
  to `withDependencies()`, such as `packages/*/vendor`, is not checked and not found.
- Two classes in one file: the second is found only once the file has been read for
  the first.
- A dependency that cannot be parsed stops the run only when a rule reaches it.
