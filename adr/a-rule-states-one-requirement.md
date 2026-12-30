# A rule states one requirement

## Context

A rule is also how a team writes down a decision, and the reason given in
`because()` is what the report shows to whoever has to fix the violation.

## Decision

A rule has exactly one `should()` and exactly one `because()`, and neither can be
left out: there is no `Rule` before `because()` is called. Two requirements are two
rules, each with its own reason.

Selectors can be as many as needed, added with `andThat()`, because they only say
more precisely what the rule is about.

## Rejected alternatives

**`andShould()`, as in 1.x.** One sentence that explains two unrelated requirements
explains neither. A good test makes one assertion for the same reason.

**An optional reason.** The report would have nothing to say about why the rule
exists.

## Consequences

- Two requirements on the same classes repeat the selectors. A config is PHP, so
  they can go in a variable.
