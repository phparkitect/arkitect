# Architecture decisions

Each file is a decision in force and the reasons for it, and its name says what
was decided. When a decision changes, its file is updated in the same pull
request that changes the behaviour, and renamed if the name is no longer true.
What was chosen before joins the rejected alternatives. The history is in git.

A decision belongs here when someone could reasonably reopen it and the code
does not show why it was made.

- [Negated checks are classes](negated-checks-are-classes.md)
- [Namespaces end with a separator](namespaces-end-with-a-separator.md)
- [`*` never crosses a separator](star-never-crosses-a-separator.md)
- [Selectors and constraints are separate types](selectors-and-constraints-are-separate-types.md)
- [Undecidable classes are not violations](undecidable-classes-are-not-violations.md)
