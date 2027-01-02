# Architecture decisions

Each file is a decision in force and the reasons for it, and its name says what
was decided. When a decision changes, its file is updated in the same pull
request that changes the behaviour, and renamed if the name is no longer true.
What was chosen before joins the rejected alternatives. The history is in git.

A decision belongs here when someone could reasonably reopen it and the code
does not show why it was made.

## What is read

- [Inheritance is read from source](inheritance-is-read-from-source.md)
- [Dependencies are read on demand](dependencies-are-read-on-demand.md)
- [Dependencies are not checked](dependencies-are-not-checked.md)
- [Every declaration of a name counts](every-declaration-of-a-name-counts.md)
- [Function calls are dependencies](function-calls-are-dependencies.md)
- [Attributes belong to what they are written on](attributes-belong-to-what-they-are-written-on.md)
- [Docblock names need an import](docblock-names-need-an-import.md)

## Rules

- [Selectors and constraints are separate types](selectors-and-constraints-are-separate-types.md)
- [A rule states one requirement](a-rule-states-one-requirement.md)
- [Negated checks are classes](negated-checks-are-classes.md)
- [`except()` takes only class names](except-takes-only-class-names.md)
- [Namespaces end with a separator](namespaces-end-with-a-separator.md)
- [`*` never crosses a separator](star-never-crosses-a-separator.md)
- [Names are case-sensitive](names-are-case-sensitive.md)
- [Inheritance checks are transitive by default](inheritance-checks-are-transitive-by-default.md)
- [Undecidable classes are not violations](undecidable-classes-are-not-violations.md)
- [Impossible requirements are not violations](impossible-requirements-are-not-violations.md)
- [A run that checks nothing fails](a-run-that-checks-nothing-fails.md)

## Config

- [The config says what to check](the-config-says-what-to-check.md)
- [Configs pass lists as arrays](configs-pass-lists-as-arrays.md)

## Reports and baseline

- [The baseline ignores lines and messages](the-baseline-ignores-lines-and-messages.md)
- [There is no generic JSON report](there-is-no-generic-json-report.md)

## The project

- [No compatibility with 1.x](no-compatibility-with-1x.md)
- [No PHPUnit integration](no-phpunit-integration.md)
- [No console library](no-console-library.md)
- [Code is grouped by component](code-is-grouped-by-component.md)
