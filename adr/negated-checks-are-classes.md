# Negated checks are classes

## Context

Rules often need to say "not": every class outside a namespace, no dependency
on these functions. That can be a class for each negated check, or one `Not`
that wraps any other check.

## Decision

A negated check is a class named for what it does. There is no `Not`, neither
in `that()` nor in `should()`:

```php
Rule::allClasses()
    ->that(new Selector\NotResideInNamespace('App\Legacy\\'))
    ->should(new Constraint\NotDependOnTheseFunctions(['dd', 'dump']))
    ->because('debug code must not reach production');
```

Negated classes are added one at a time, when someone needs one, and only when
the name says without ambiguity what the class reports.
`NotDependOnTheseNamespaces` and `DependOnlyOnTheseNamespaces` look like
opposites and are not: the first says what is forbidden, the second forbids
everything it does not list. If no clear name can be found, the check is not
added: a known limitation is better than an ambiguous rule.

## Rejected alternatives

**`Not` around a constraint.** A constraint that is satisfied reports nothing,
so `Not` would have no message for the violation it has to report, and no `key`
to recognise it by in the baseline. The shape changes too:
`DependOnlyOnTheseNamespaces` reports each offending dependency on its own line,
and its negation could only report one violation for the whole class. Making it
work would take two messages for every constraint, composed keys, and a rule for
negating a check that could not be decided.

**`Not` around selectors only.** This would work: a selector answers yes, no or
unresolved, and negating it swaps the first two. But there would be two ways to
negate, depending on which half of the rule is being written.

**A negated class for every check.** Each class nobody asked for is one more name
in autocomplete to read past.

## Consequences

- A negation that does not exist yet has to be added to arkitect, or written as
  a custom check in the project that needs it.
- Adding one later breaks no existing config, so waiting for a real need costs
  nothing.
