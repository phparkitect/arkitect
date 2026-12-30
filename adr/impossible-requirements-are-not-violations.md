# Impossible requirements are not violations

## Context

"Everything in the domain must be final" also selects the interfaces there, and an
interface cannot be final.

## Decision

When PHP does not allow what a rule asks of a class, the class is skipped: it is
not a violation and it does not make the run fail. The report mentions it only when
the rule could be applied to none of its classes, because then the rule protects
nothing:

```
! "everything is final" matched 2 classes its should() cannot apply to
    src/Repo.php:3    an interface cannot be final
    src/Store.php:3   an abstract class cannot be final
```

Only a fact about PHP makes a requirement impossible. "Classes in `App\Legacy` are
exempt" is a choice, and belongs in the selectors.

## Rejected alternatives

**Reporting a violation.** No edit could fix it.

**Always reporting the skipped classes.** Whoever writes that rule means the
classes, and is not surprised that the interfaces were skipped. A warning on every
run teaches people to ignore the output.

**Deciding by kind of declaration.** An abstract class is a class like any other,
and it cannot be final either.

## Consequences

- An enum passes a rule asking for final classes: it is final, although it cannot
  say so.
