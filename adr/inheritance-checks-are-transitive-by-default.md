# Inheritance checks are transitive by default

## Context

"Implements `Contract`" can mean that the class declares it, or that it gets it
from a parent as well. The same goes for using a trait.

## Decision

`Implement` and `Extend` follow the whole chain. To ask only about what the class
declares, there is a second argument: `new Implement('App\Contract', Depth::Direct)`.

`HaveTrait` does the same, and also counts the traits used by other traits.

## Rejected alternatives

**Direct by default.** A class that inherits an interface from its parent really
does implement it, and would be reported as if it did not.

**A second pair of classes.** They would be two more names for each check, and two
more again for each negation.

## Consequences

- The transitive form can meet an ancestor or a trait that was not read, and then
  the class is reported as [undecidable](undecidable-classes-are-not-violations.md).
  `Depth::Direct` never does.
- With `Depth::Direct` the target itself does not pass, since a class does not
  declare itself as its own parent, nor a trait use itself.
