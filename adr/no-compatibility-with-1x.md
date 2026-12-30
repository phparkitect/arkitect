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

**A compatibility layer.** The change is in the contract itself, one type that became
two and a different `evaluate()`, and a layer on top cannot hide that.

## Consequences

- Upgrading takes work, on the config and on every custom expression.
- The `Architecture` builder is not in 2.0.
- Neither is `debug:expression`, which was awkward to use: it waits for someone to
  ask for it.
