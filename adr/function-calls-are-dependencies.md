# Function calls are dependencies

## Context

`config()` called inside `App\Domain` ties the domain to a framework, and no type
shows it.

## Decision

A class depends on the functions it calls, as it does on the classes it uses. Both
kinds are in the same collection, so a constraint about dependencies covers
functions unless it says otherwise.

`DependOnlyOnTheseNamespaces` always allows the functions compiled into PHP, as it
does with classes. `NotDependOnTheseFunctions` forbids particular ones.

## Rejected alternatives

**Two collections, one for classes and one for functions.** Whoever writes a
constraint and forgets the second would check too little, in silence. With one
collection, forgetting to tell them apart checks too much, and that shows.

**Rules about functions.** Rules judge classes only. Nobody has asked for more.

## Consequences

- A function in the global namespace, such as Laravel's `config()`, has no
  namespace to list, so `DependOnlyOnTheseNamespaces` cannot allow it.
- What a function calls is reported by no rule, and a class that calls it does not
  inherit its dependencies.
- Calls through a variable, callables written as strings and constants are not
  collected.
