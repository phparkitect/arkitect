# Names are case-sensitive

## Context

PHP ignores case in the names of classes, functions and namespaces: `dd()` and
`DD()` are the same call.

## Decision

A name or pattern in a rule is compared as it is written, and has to be written as
it is declared. This holds for every rule.

Case is ignored only where arkitect has to find out what the code refers to: which
function a call reaches, and whether a class or function is internal to PHP.

## Rejected alternatives

**Ignoring case, as PHP does.** `*Controller` would accept `Ordercontroller`, which
is just what a naming rule is there to catch.

**Ignoring it for dependencies and namespaces, and not for naming rules.** There
would be two behaviours to remember instead of one, for a case that hardly ever
happens.

**A warning when a name matches except for its case.** Every constraint would need
one more kind of result to report it.

## Consequences

- A rule that forbids `dd` does not see `DD()`. It is rare: of 22,811 dependencies
  in `vendor/` on names declared there, none differs in case from its declaration.
- If it happens in practice, the way out is one check per run comparing the names
  used with the ones declared, not a different comparison in the rules.
