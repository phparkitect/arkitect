# A run that checks nothing fails

## Context

A typo in a `that()`, or a namespace that was renamed, leaves a rule that matches no
class. A rule can also require something that is impossible for every class it selects,
and a config can end up with no rules at all. None of them finds a violation, just like
a project that respects its rules.

## Decision

`check` exits `1` when a rule matches no class, when its `should()` cannot apply to
any of the classes it selects, and when the config has no rules. The `✓` is printed
only when the run exits `0`.

```
! "the domain does not know how it is stored" matched no classes

126 classes, 7 rules, no violations
```

## Rejected alternatives

**Only a warning.** Nobody reads the output of a green job: two of the rules Sylius
runs in CI match nothing.

**An option for a rule to say that matching nothing is fine.** Such a rule is usually
outdated or wrong. One that keeps something from coming back can be written about the
classes that must not do it, and then it matches them.

## Consequences

- A rule cannot be written ahead of the code it is about: it fails until the first
  class exists.
- Deleting or moving the last class a rule is about fails the run until the rule is
  changed or removed.
