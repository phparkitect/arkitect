# Impossible requirements are not violations

## Context

"The domain is final" also selects the interfaces there, and an interface cannot be
final. Neither can an abstract class, and that one may be a surprise: anyone can
extend it, in a domain whose rule says it is final.

## Decision

When PHP does not allow what a rule asks of a class, the class is skipped: it is
not a violation and it does not make the run fail. The report always lists the
skipped classes:

```
! "the domain is final" cannot apply to 2 of the 3 classes it selects:
  narrow its that() to leave them out
    src/Domain/Base.php:3  an abstract class cannot be final
    src/Domain/Repo.php:3  an interface cannot be final

✓ 3 classes, 1 rule, no violations
```

The warning goes away when the rule says which classes it is about:

```php
Rule::allClasses()
    ->that(new Selector\ResideInNamespace('App\Domain\\'))
    ->andThat(new Selector\IsClass())
    ->andThat(new Selector\IsNotAbstract())
    ->should(new Constraint\IsFinal())
    ->because('the domain is final');
```

When all the classes of a rule are skipped, the rule checks nothing and the run
[fails](a-run-that-checks-nothing-fails.md).

Only a fact about PHP makes a requirement impossible. "Classes in `App\Legacy` are
exempt" is a choice, and belongs in the selectors.

`--format=gitlab` leaves out a warning that does not fail the run, since that report
holds only what does.

## Rejected alternatives

**Reporting a violation.** No edit could fix it.

**Reporting the skipped classes only when all of them are.** A class the rule does
not protect would go unmentioned in a green run.

**Deciding by kind of declaration.** An abstract class is a class like any other,
and it cannot be final either.

## Consequences

- An enum passes a rule asking for final classes: it is final, although it cannot
  say so.
- A rule about everything in a namespace warns on every run until its `that()` is
  narrowed.
