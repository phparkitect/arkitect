# Namespaces end with a separator

## Context

PHP lets a class and a namespace share a name: `App\Clock` can be both. A rule is
built before any file is parsed, so the string is all there is to tell which one
was meant.

## Decision

A namespace is written with a separator at the end, a class or function name
without:

```php
new Constraint\NotDependOnTheseNamespaces(['App\Infrastructure\\']);
new Constraint\NotDependOnTheseClasses(['App\Clock']);
```

Each spelling is an error in the other's place, raised when the config is loaded.

A namespace contains what is declared in it or beneath it, and never the class
that shares its name: `App\Clock\` does not contain the class `App\Clock`.

## Rejected alternatives

**No separator, always read as a namespace.** The rule already says namespace in
its name, so the string is not ambiguous for arkitect. It is for whoever writes
it: `DependOnlyOnTheseNamespaces(['App\Clock'])` looks like it allows the class,
and was accepted without allowing it.

**No separator, matching both.** Rules used to do this:
`ResideInNamespace('App\Domain')` also selected the class `App\Domain`, which is
declared in `App`. A rule about namespaces has to read its argument as a namespace.

**An optional separator in namespaces, and an error in class names.** It saves the
awkward `\\`, which PHP itself never needs when naming a namespace, and leaves 1.x
configs as they are. But `DependOnlyOnTheseNamespaces(['App\Clock'])` would still be
accepted. Being clear is worth one more character.

## Consequences

- Inside quotes PHP needs the last separator doubled, `'App\Domain\\'`, because
  `\'` would escape the quote. The error message shows the correct spelling.
- Every config written for 1.x has to change, as described in `UPGRADE.md`.
- Particular classes cannot be named in a rule about namespaces, which is what
  `NotDependOnTheseClasses` is for.
- Directories are not affected: a file and a directory cannot share a name, so
  `src/Domain` and `src/Domain/` are the same.
