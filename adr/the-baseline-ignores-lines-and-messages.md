# The baseline ignores lines and messages

## Context

A baseline has to recognise the same violation in the next run, after the code
around it has changed and after arkitect has been updated.

## Decision

A violation is identified by the class, the constraint, and what it is about, such
as the forbidden dependency. Nothing else is stored in the file.

Each entry accepts one occurrence. A class that uses a forbidden name three times
has three entries, and the fourth use is reported.

GitLab's `fingerprint` is built from the same identity.

## Rejected alternatives

**The line number.** It changes whenever something above it does.

**The message.** Improving its wording would invalidate every baseline in use.

**One entry for any number of occurrences.** New uses of a dependency already
accepted would go unnoticed.

**A `count` field.** With one entry per occurrence, a diff shows entries added and
removed rather than a number that changed.

## Consequences

- When several violations are identical, which one is reported as the new one is
  arbitrary. How many are new is not.
- Renaming a class, or a constraint, makes its violations new.
- A 1.x baseline cannot be converted, and has to be generated again.
