# No compatibility with 1.x

## Context

2.0 is written from scratch, and changes what a rule is made of: `Expression`
becomes `Selector` and `Constraint`, and `evaluate()` has a different signature.

## Decision

2.0 does not run 1.x configs or custom expressions, and has no deprecation period
of its own. 1.x keeps being maintained in parallel, and `UPGRADE.md` says what to
change.

What does carry over is what 1.x learned about PHP: its parser's test cases are in
`EdgeCasesFromV1Test`, with the reason wherever 2.0 answers differently on purpose.

## Rejected alternatives

**A compatibility layer.** It cannot tell whether an old expression is a selector or
a constraint, which is the very thing that changed.

**Old and new code side by side during the rewrite.** Two implementations to keep
correct, and an intermediate state to design and then throw away.

## Consequences

- Upgrading takes work, on the config and on every custom expression.
- The `Architecture` builder and `debug:expression` are not in 2.0.
