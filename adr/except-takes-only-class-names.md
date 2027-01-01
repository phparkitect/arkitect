# `except()` takes only class names

## Context

Some rules hold for every class but a few. In 1.x `except()` takes a class, a
namespace or a pattern, and nothing in the config or in the output tells the three
apart.

## Decision

`except()` takes whole class names, and comes right after `allClasses()`:

```php
Rule::allClasses()
    ->except(['Arkitect\Parser\ClassParser'])
    ->should(new Constraint\NotDependOnTheseNamespaces(['PhpParser\\']))
    ->because('only the parser adapter knows which library reads PHP source');
```

A name that no class answers to is reported.

## Rejected alternatives

**Patterns and namespaces.** A pattern may rightly match nothing, so one that
excludes nothing could not be told from a typo. To leave out a namespace or a
directory there are `NotResideInNamespace` and `NotResideInDirectory`.

**`except()` after a `that()`, with class names or with a selector.** What it means
would depend on the rule it is written in.

**File paths.** "All classes except this file" does not read well: the rule is about
classes, so its exceptions are classes too.

## Consequences

- Several classes are listed one by one, or left out by namespace or directory
  with a selector.
