# Selectors and constraints are separate types

## Context

A rule has two halves: `that()` says which classes it is about, `should()` says
what they must satisfy. Many checks make sense in both, such as residing in a
namespace or extending a class. In 1.x one type, `Expression`, served both.

## Decision

They are two types. A `Selector` goes in `that()` and answers whether the rule is
about a class. A `Constraint` goes in `should()` and reports what is wrong with
it. A check useful in both halves is two classes with the same name,
`Selector\ResideInNamespace` and `Constraint\ResideInNamespace`.

- **A constraint says more than yes or no.** `DependOnlyOnTheseNamespaces`
  reports each offending dependency on its own line. In `that()` it would mean
  nothing, and now PHP itself refuses it there.
- **The same question can need two answers.** "Classes that extend X" leaves X
  out, so a rule about the children does not judge the parent. "Must extend X"
  lets X through, so a base class can live beside its children.

## Rejected alternatives

**One type for both halves.** It has to find out at runtime which half it is in.
In 1.x that was `appliesTo()`, which meant "leave this class out" in `that()` and
"nothing to check here" in `should()`.

**One class implementing both interfaces.** It would force one answer where the
two halves need different ones.

## Consequences

- Some names exist twice, and a config has to say which one it means. Importing
  the two namespaces and writing `Selector\` and `Constraint\` does it.
- The logic is not duplicated: both `ResideInNamespace` use the same
  `NamespacePattern`.
- Selectors know nothing about violations. `phparkitect.php` checks it.
