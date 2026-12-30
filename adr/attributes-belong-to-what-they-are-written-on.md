# Attributes belong to what they are written on

## Context

An attribute can be on a class or on one of its members. In 1.x a class has them
all, so `HaveAttribute('Entity')` is true of a class whose method carries it.
Nobody asked for that: it came from collecting dependencies more thoroughly.

## Decision

A class has the attributes written on its own declaration. One written on a member
is a dependency of the class, like any other name, and nothing more.

## Rejected alternatives

**Counting the attributes of members too, as 1.x does.** A rule about controllers
marked with `#[AsController]` would also select classes that are not. PHP keeps
them apart as well: `ReflectionClass::getAttributes()` does not return those of a
method.

## Consequences

- A 1.x rule that relied on an attribute on a member does not find it any more.
