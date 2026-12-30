# Dependencies are parsed but not checked

## Context

Following inheritance takes the source of the dependencies: a project class that
extends a vendor class inherits that class's ancestors too. But rules about
`vendor/` would report code its author cannot change.

## Decision

Everything under the root is parsed, and rules judge everything except the
directories holding dependencies. Those are `vendor` unless the config says
otherwise with `withDependencies()`, whose list replaces the default.

`withoutScanning()` is a separate thing: those files are not read at all, so
nothing can be resolved through them. It is for files whose presence stops the
run, such as a fixture broken on purpose.

## Rejected alternatives

**Leaving dependencies out with a selector in each rule.** One rule that forgets it
reports thousands of violations. Whose code it is does not depend on the rule.

**Choosing the directories to check, as 1.x does with `ClassSet`.** It ties what
is read to what is judged. To apply a rule to some directories only, there are
`ResideInDirectory` and `NotResideInDirectory`.

**Adding to the default instead of replacing it.** The list in the config would not
be the whole answer.

**Skipping `build` or `var/cache` by default.** They are conventions of some
projects, and in others they would hide real code without saying so.

## Consequences

- A nested `vendor`, as in a monorepo, has to be declared:
  `packages/*/vendor`. Otherwise it is judged like the project's own code.
- Every run parses the dependencies too.
