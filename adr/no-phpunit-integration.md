# No PHPUnit integration

## Context

1.x ships a PHPUnit constraint to check rules inside a test suite. It is not
documented, the assertion that makes it convenient is only in 1.x's own tests, and
it extends a PHPUnit class although PHPUnit is not a dependency.

## Decision

2.0 has no PHPUnit integration. Rules are checked with `arkitect check`.

## Rejected alternatives

**Porting it as it is.** It would carry over something undocumented that may not
even load.

**Finishing it.** Nobody has asked for it, and it would be a second way to run the
same rules.

## Consequences

- Who needs it can call `Rule::check()` from a test.
- If someone asks, it is a few lines on top of that.
