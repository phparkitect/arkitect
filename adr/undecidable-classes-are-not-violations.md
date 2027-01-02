# Undecidable classes are not violations

## Context

Whether a class is a `Contract` can depend on an ancestor that was not found,
because its package is not installed or Composer does not know where it is.
Whether it uses a trait can also depend on another trait that was not. The honest
answer is then neither yes nor no.

## Decision

A class that could not be checked is reported as such, apart from violations, and
the run does not pass:

```
! could not check 1 class, because a class or trait needed to decide was not
  found. Check that its package is installed, and that withoutScanning() does
  not leave it out. If Composer does not know where it is, say so under
  "autoload-dev" in composer.json, then run composer dump-autoload:
    "classmap": ["vendor/acme/package/src"]
    src/Api/Controller.php:10   cannot be checked against App\Contract: Acme\Base not found
```

- **It is not a violation.** A violation says the code breaks a rule; this says
  that something is missing from what arkitect was given to read.
- **It cannot enter the baseline.** Otherwise it would be accepted once and never
  mentioned again.
- **It does not stop the run.** The other classes are checked and reported.
- **It holds for selectors too.** When it is not clear whether a rule is about a
  class, that is reported, unless another selector of the same rule already
  leaves the class out.

## Rejected alternatives

**Counting it as a violation.** It would accuse code that may be correct, and
the baseline would hide it for good.

**Taking it as a no.** 1.x did, when a class could not be autoloaded. In a
selector it drops the class from the rule without a word; in a constraint it
reports a violation that may not exist.

**Stopping at the first one.** One class would cost the report on all the others.

**A separate exit code.** It is `1`, as for violations: CI could not act
differently on the two.

## Consequences

- The dependencies a class inherits from, and the traits it uses, have to be
  installed and known to Composer.
- Generating a baseline is not always enough to make `check` pass.
- Classes built into PHP have no source to read, so they are asked of the PHP
  running arkitect. Without that, every custom exception would be undecidable.
