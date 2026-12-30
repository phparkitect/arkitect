# Inheritance is read from source

## Context

"Is this class a `Contract`?" can be answered by PHP, loading the class, or by
reading the source of the class and of its ancestors. 1.x loads classes, so its
answers depend on the autoloader and on the machine it runs on.

## Decision

Arkitect reads the source of the project and of its dependencies, and follows
inheritance through what it read. It never loads the analysed code.

There is one exception. A class compiled into PHP, such as `RuntimeException`,
has no source to read, so arkitect asks the PHP it is running on. That happens
after parsing, with autoloading off, so what is parsed does not depend on the
machine.

## Rejected alternatives

**Reflection, or `is_a()` with autoloading.** It runs the project's code, needs a
working autoloader, and its answers cannot be cached reliably. When a class cannot
be loaded the answer is a silent no.

**No exception for internal classes.** Every custom exception extends one, and no
rule about inheritance could be decided for any of them.

## Consequences

- The dependencies have to be parsed too: see
  [Dependencies are parsed but not checked](dependencies-are-parsed-but-not-checked.md).
- When an ancestor is missing the answer is neither yes nor no: see
  [Undecidable classes are not violations](undecidable-classes-are-not-violations.md).
- Internal means internal to the PHP running arkitect, extensions included. A
  class from an extension that is not installed there is not recognised.
