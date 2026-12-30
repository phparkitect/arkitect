# Architecture decisions

Each file is a decision in force and the reasons for it, and its name says what
was decided. When a decision changes, its file is updated in the same pull
request that changes the behaviour, and renamed if the name is no longer true.
What was chosen before joins the rejected alternatives. The history is in git.

A decision belongs here when someone could reasonably reopen it and the code
does not show why it was made.

## What is read

- [Inheritance is read from source](inheritance-is-read-from-source.md)
- [Dependencies are parsed but not checked](dependencies-are-parsed-but-not-checked.md)
- [Every declaration of a name counts](every-declaration-of-a-name-counts.md)
- [Function calls are dependencies](function-calls-are-dependencies.md)
- [Attributes belong to what they are written on](attributes-belong-to-what-they-are-written-on.md)
- [Docblock names need an import](docblock-names-need-an-import.md)

## Rules

- [Selectors and constraints are separate types](selectors-and-constraints-are-separate-types.md)
- [Negated checks are classes](negated-checks-are-classes.md)
- [Namespaces end with a separator](namespaces-end-with-a-separator.md)
- [`*` never crosses a separator](star-never-crosses-a-separator.md)
- [Undecidable classes are not violations](undecidable-classes-are-not-violations.md)
