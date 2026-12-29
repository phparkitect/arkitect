# PHPArkitect 2.0 — architecture PoC

A working record for the `v2-poc1` branch, written so the branch could be
rebuilt from nothing: the decisions, the reasons that are not recoverable
from the code, and the traps that cost time to find. Not a spec, and not a
history — when this branch merges its content dissolves into `docs/` and
into issues, and this file does not survive the merge.

Everything here is present tense and describes what is true now. Where a
decision reversed an earlier one, only the outcome is recorded; the path is
in the commit messages, which is where it belongs.

Guiding reference: `docs/philosophy.md`, already merged on `main`.

## Scope: a full rewrite

Every line in `src/` is written fresh. Nothing from `main` is kept,
patched, or run side-by-side as a fallback. There is no intermediate state
where old and new implementations coexist.

The one thing that crosses over is not code: it is *knowledge* of which
PHP-syntax edge cases must not regress, six years of "someone's real code
broke the parser", encoded in `main`'s
`tests/Unit/Analyzer/FileParser/` and E2E fixtures. The parser tests cross
over as `tests/Parser/EdgeCasesFromV1Test.php`: v1's cases on the v2 API,
with v1's expectations kept wherever v2 agrees, and v2's answer asserted
with the reason wherever it diverges on purpose. The E2E fixtures were not
ported.

## Evidence gathered before writing code

- **State leak, reproduced on `main`**: `ClassDescriptionBuilder` is one
  mutable instance shared across the whole traversal. A top-level function
  declared before a class leaks its parameter's dependency into that class:

  ```php
  namespace App;
  use App\Infra\Alpha;
  function helper(Alpha $a): void {}
  class Innocent {}
  ```
  `Innocent` is reported as depending on `Alpha`. It should depend on
  nothing. A correctness bug today, independent of 2.0 — fixed here by
  making parsing stateless per class, not by routing around it.

- **`vendor` parsing is cheap**, benchmarked against this repo's own
  `vendor/` (2,515 files, 20MB) with v1's parser:
  - cold parse: 5.90s (427 files/s), peak memory 52MB
  - cache serialized: 24.5MB (0.9MB gzipped)
  - warm (unserialize): 0.19s — **~3% of cold**
  - cache validation (read+hash every file): 0.05s — negligible, so no
    mtime-based shortcuts are needed
  - not measured, still a risk: memory holding tens of thousands of parsed
    classes at once on a large project (vendor trees of 15–30k files are
    common). Time is not expected to be the problem; memory might be.

## Priority: reliable and comfortable before fast

Performance work is out of scope for this PoC. The numbers above are
evidence that the approach is not obviously too slow, not a target — no
throughput or memory figure gates this. Per *Reliable first, fast second*:
a correct and pleasant tool first, then a fast one. A fast but tangled
result does not pass; a clean but unoptimized one does.

## The pipeline

Four sections follow, but only three are components. "Resolve" was a stage
on the map drawn before the code existed; what exists is a graph and the
act of building one.

### 1. Parse — pure, per file, cacheable

```
(file content, target-php-version, annotation flag) → ParsedClass
```

`Parser\ClassParser` turns one file's source into classes;
`Parser\RepositoryParser` walks a `FileRepository` and assembles a
`ParseResult`.

A `ParsedClass` declares what the file says about itself: FQCN, its own
declaration line, unresolved `extends`/`implements`/`use trait` names, type
references, attributes, docblocks — all with line numbers. Its own
declaration line matters as much as the rest: it is what a purely
structural check (`IsFinal`, with no specific referenced node) points at.

It records the **type, not the spelling**, where the two disagree: an enum
carries `isFinal: true` even though the keyword is a syntax error on an
enum. This is language knowledge and needs no runtime call, and the
alternative is worse — recording `false` makes every "must be final" rule
report an enum nobody can fix. The same principle governs names, below.

**An attribute belongs to what it is written on.** `$attributes` holds the
declaration's own; one written on a method is in `$dependencies` like any
other name and nowhere else. v1 answers both, which is what makes
`HaveAttribute('Entity')` true of a class whose *method* carries it — nobody
asked for that: #263 added the rule when only declarations were collected,
and #444/#461 widened collection to close a dependency gap, taking the rule
with it because `addAttribute()` files an attribute under both lists. PHP
keeps them apart too: `ReflectionClass::getAttributes()` does not return a
method's, and an attribute on the wrong target is an `Error` the moment
anyone instantiates it.

**Hard constraint: zero runtime calls in this stage.** No `class_exists`,
no `ReflectionClass`, no `is_a()`. This is what v1's
`ClassDescriptionBuilder::isPhpCoreClass()` violates — it makes parse
output depend on which extensions happen to be loaded on the machine
running it, the "cache that is occasionally wrong" the philosophy rules
out. That filter lives in `Resolve\InternalClasses` and
`Resolve\InternalFunctions` instead, outside the cached stage.

`vendor/` runs through the identical pipeline, no special-casing. This is
required for inheritance resolution to be correct at all: a project class
extending a vendor class needs that class's own ancestors. Caching is a
secondary benefit — vendor does not change between runs, so its hit rate
is effectively 100% after the first.

**Cache key**: file path + content hash + target-php-version + annotation
flag + arkitect version. Not mtime: validation cost is negligible even at
2,500 files.

#### How the collector avoids the state leak

`ClassCollector` holds no instance state — every method is a pure function
of its arguments. Declarations and the facts inside them come from
independent recursive walks: `findClasses` looks for named class-like
declarations, while `collectTypeReferences`/`collectFunctionCalls`/
`collectTraits`/`collectDocBlocks` look for facts inside *one* declaration's body and are only ever called
with that body as their root. The state leak is structurally impossible as
a result, not guarded against: no code path hands a top-level function's
body to the dependency walk.

A stateful alternative — a `NodeVisitorAbstract` with a stack of mutable
accumulators pushed and popped around declarations — also fixes the leak,
but by checking "is the stack empty" at every call site: a guard to
remember rather than a state that cannot exist. Rejected for that reason;
do not reintroduce it.

#### Docblock resolution

Docblocks carry types PHP does not: `@var`, `@param`, `@return` and
`@throws` open with a type expression, and a Doctrine-style annotation
(`@Assert\NotBlank`) is a class reference in the tag name itself. Both are
read, and each name is reported at the line of its own tag rather than at
the first line of the docblock it sits in.

A name is taken only where the file determines it: fully qualified after a
leading `\`, or with a first segment the file imports — which is what
resolves `@Assert\NotBlank` through `use ... as Assert`. A short name with
no matching import is left alone, and not resolved into the file's own
namespace the way v1 does it and the way PHP does it for code.

Three reasons, measured on `vendor/` rather than argued. Resolving would add
8,320 references, of which 6,845 — 83% — name nothing that exists:
`PhpParser\string`, `PhpParser\int`, `PhpParser\Builder\this`. Getting them
back out takes the keyword list this rule makes unnecessary, and no list can
be complete, because `@template` names a type per class (44 in `vendor/`:
`T`, `TRejected`, `TFixerInputConfig`) that only its author knows. And the
1,454 real ones cannot change a verdict: a name resolved in the file's own
namespace lands in the namespace of the class that wrote it, where no
"depends only on" or "nothing outside" rule can be tripped by it.

The open case is a *multi-segment* short name — `@param Sub\Thing` written
inside `App\Domain` — which lands below the class's namespace rather than in
it, and could cross a boundary. Reopen this when a real one shows up.

There is no keyword list for code either, and never was: only a
`Node\Name\FullyQualified` becomes a dependency, so `int` and `array` fall
out as `Node\Identifier` and `self`/`static`/`parent` as unqualified names.
The AST tells types from keywords structurally; a docblock is text, and the
import rule is what stands in for that structure.

`use function` and `use const` are kept out of the import map for the same
reason: they name things no type expression can mean, and `use function
assert` was enough to make `@param assert` a dependency on a class named
`assert`.

Checked against `vendor/` before being believed: 2,663 files, 0 parsing
errors, and 1,198 type references found that the code alone does not state
(+5%). One of them is wrong — `@param list<\SIG*>` in symfony/process, a
glob written where a type goes — and it stays wrong rather than being
special-cased, until a real case makes that ratio worth code.

v1's `parseCustomAnnotations` switch has no equivalent yet: annotations are
always read.

#### Function calls

Calling a function is a dependency like any other: `config()` inside
`App\Domain` ties the domain to a framework without a type to show for it.
`ParsedClass::$dependencies` therefore holds both kinds, `ClassDependency`
and `FunctionDependency`, in one collection. A constraint that walks it
covers functions without its author having to think of them, and the ones
named after a kind narrow with `instanceof`: forgetting to narrow checks too
much, where two collections would have made forgetting check too little.
"Class" in these names means anything `ParsedClass` can be, interfaces,
traits and enums included.

A call written without a namespace inside one, and not imported, is the
function of that namespace if it exists and the global one otherwise. That
takes every declaration in the project, so `ClassParser` leaves it open and
`RepositoryParser` settles it once all files are read. A function declared
where nothing was parsed reads as the global one.

A function internal to PHP is always allowed by `DependOnlyOnTheseNamespaces`,
as an internal class is. A polyfill is internal or not depending on the PHP
running arkitect, which is what internal means.

Measured on `vendor/`, 2,620 classes: 11,161 calls by name, 10,930 of them
to internal functions, leaving 231 next to 24,971 class dependencies. Not
collected: calls through a variable (225), which name nothing, callables
written as strings, and constants.

A function is something a class depends on, never something a rule judges:
`Rule::allClasses()` selects classes. If `App\Domain\total()` calls
`config()`, no rule reports it, and a class calling `total()` depends only
on its own namespace. Closing that takes rules about functions, which
nothing has asked for.

Property hooks (8.4) needed no special handling — the per-node dispatch and
generic recursion already do the right thing, confirmed by tests rather than
assumed.

### 2. The class graph

```
all ParsedClass (project + vendor) → ClassGraph → Membership
```

In memory, per run, not cached: linking, not parsing — no file I/O, no AST.

`ClassGraph` is the interface: `isA()` and `hasAncestor()`, each answering
`Membership::Yes|No|Unknown`. `ParsedClassGraph` is the one implementation,
an index over the parsed set. If an ancestor cannot be found anywhere, the
graph says so rather than silently resolving to `false` — which is what
v1's `is_a($fqcn, $allowed, true)` does when the class is not autoloadable.

This is what replaces the reflection-based approach `#582` proposed:
`IsA`/`Implement`/`Extend` are graph queries over parsed data, not runtime
calls (`#169`). Reflection was rejected as *the answer* because it
reintroduces a runtime dependency and is not reliably cacheable. One narrow
question survives, because parsed data cannot answer it even in principle:

**Internal classes.** A class compiled into PHP — `RuntimeException`,
`ArrayObject`, equally `PDO` — has no source file, so it can never be in
the parsed set however much is parsed. Treating that dead end as unknown
made every descendant of one unanswerable: `App\MyEx extends
\RuntimeException` came back `Unknown` for *every* target, which is every
custom exception in every project. So when a name is missing from the
parsed set, `ClassGraph` asks `Resolve\InternalClasses`:

- internal ancestor, user-defined target → **`No`**, definitively. An
  internal class only inherits from other internal ones, since no C
  extension can name a user-defined type. An inference, not a lookup.
- internal ancestor, internal target → **ask the runtime**. Deterministic,
  and the same answer on any machine with the same extensions loaded.
- anything else → **`Unknown`**, which now means only what it should: this
  name has source somewhere and it was not in what we parsed.

`InternalClasses` is named for what it tests, `ReflectionClass::isInternal()`,
true for extension classes as well as PHP's own. It keeps autoloading off:
internal symbols are present without it, and running the autoloader would
execute project code to answer a name lookup.

**`hasAncestor()` is not `isA()`**, and `Extend` would be a synonym for
`IsA` without the distinction: it follows the `extends` chain only, so an
implemented interface is a supertype but not an ancestor, and a class is a
subtype of itself but not its own ancestor. Both queries match a declared
parent by name *before* walking into it, so extending a class nobody parsed
still answers definitively.

**A selector leaves its target out, a constraint lets it through.**
"Classes that extend X" does not include X, so a rule about the children
never judges the parent. "Must extend X" passes on X itself, so a base
class can live beside its children without breaking the rule that asks for
it. `Implement` works the same way. `IsA` includes its target in both
places, and `Depth::Direct` asks only what the class declares, so there X
does not pass.

Verified across the boundary that justifies parsing `vendor/` at all:
`tests/Resolve/ProjectAndVendorTest.php` parses a project-side fixture and
nikic/php-parser's real source, merges them into one graph, and confirms a
direct and a transitive relationship that only resolve because the vendor
side's own ancestor chain is visible (`App\MyVisitor extends
NodeVisitorAbstract`, which itself `implements NodeVisitor` — a real edge
inside php-parser, not a fixture).

**Each name is visited once per question.** PHP refuses an inheritance
cycle only when it loads the class, so parsed source can contain one:
`symfony/var-dumper` ships a fixture that extends itself. Going round a
cycle adds nothing to the answer: it is `No` when every parent is known,
`Unknown` when one is not. Where two paths meet, a `Yes` on either wins,
and an `Unknown` on either is never reported as a `No`.

**Traits are not parents.** Using one makes a class no subtype of it, and a
trait nobody parsed leaves nothing unknown, since a trait can neither
extend a class nor implement an interface. Conflicts between trait methods
are invisible here: the graph holds no methods, and no rule asks about
them.

**A name declared more than once has the parents of every declaration**, so
the order files are read in changes no answer. It is what dependencies
already do: a class used inside an `if` counts whatever the condition says.
Most duplicates in one project are exactly that — a polyfill, or two
branches of one `if` that extend different classes depending on the PHP or
the library installed — and reading the source cannot tell which one PHP
would load. Between two branches of an `if`, PHPStan and Psalm take the
first declaration and Deptrac the last, and none of them says so.

What it costs: "must implement C" passes when only one declaration does,
and a selector picks the class. The case where that is wrong is a composer
project nested in another, whose two versions of a library are not
alternatives. With `tools/psalm/vendor` installed, 541 names are declared
more than once here and 5 of them disagree on their parents, 3 of those
between two versions of `symfony/console`. Keeping the two projects apart
is the project-structure port's job.

The run stops only when a name is declared in several files and at least one
belongs to the project: a copied file nobody renamed, or a class that
`vendor/` declares too. PHP loads one of them, and rules would judge the
others as well. Duplicates among dependencies are not the reader's to fix,
and several declarations in one file are deliberate. A project that keeps
two such files on purpose, stubs or fixtures, names their directory in
`withDependencies()`, or in `withoutScanning()` when nothing needs to resolve
through them.

### 3. Evaluate — two contracts, not one

```php
namespace Arkitect\Evaluate\Selector;

interface Selector      // what the rule is about — that()
{
    public function matches(ParsedClass $class, ClassGraph $classGraph): Selection;
}

namespace Arkitect\Evaluate\Constraint;

interface Constraint    // what it requires — should()
{
    public function evaluate(ParsedClass $class, ClassGraph $classGraph): Outcome;
}
```

`evaluate()` returns rather than mutating an accumulator passed in (`#670`),
which is what lets `Violations` be immutable. `ClassGraph` is a parameter
and not a constructor dependency, because the config builds constraints
before anything has been parsed.

**Selectors and constraints are separate classes**, not one class
implementing both interfaces, even where they share a name
(`ResideInNamespace` exists in both namespaces). Two reasons, both load
bearing:

- A constraint is strictly richer than a predicate.
  `DependOnlyOnTheseNamespaces` reports one violation per offending
  dependency, each on its own line, and no boolean expresses that. The type
  system now rejects `that(new DependOnlyOnTheseNamespaces(...))`, which v1
  accepted and did something incoherent with.
- The same question gets different answers in the two positions. An
  unresolvable ancestor chain is recorded per class by a constraint; for a
  selector it decides nothing, so `matches()` returns a `Selection` rather
  than a bool. One shared class would have forced one answer.

The duplicated names cost nothing: both `ResideInNamespace` classes
delegate to the same `NamespacePattern`, so the logic lives once. Nothing under
`Evaluate\Selector` references `Violation`, which `phparkitect.php` checks as a
rule rather than leaving as an intention.

#### Three outcomes, not two

A violation claims the code breaks a rule. Two other things are not that,
and each has its own channel:

- **Unresolved** — the tool could not decide, because an ancestor was never
  parsed. A gap in our input, not a fault in the code. Folding it into
  violations had a concrete cost: the baseline keys on violations, so a
  resolution failure could be accepted once and hidden forever, freezing a
  broken parse scope into the project's accepted state. `isConclusive()` is
  false whenever anything went unresolved, whatever the violation count.
  Collected rather than thrown: one undecidable class must not cost the
  report on the other five hundred. A file that could not be parsed is the
  opposite case and stops the run before any rule is checked — a rule over
  a partial parse can pass for the wrong reason, and a baseline generated or
  pruned from one records a project that is not this one. A class of the
  project declared in another file too stops it as well, every declaration
  listed.
- **Not applicable** — the requirement is impossible for this class.
  `IsFinal` on an interface asks for an edit the compiler refuses, as it
  does on traits and enums, and on abstract classes.

  Applicability is **not** determined by `ClassKind`: an abstract class is
  an ordinary class and still cannot be final, so a design keyed on kinds
  would have looked complete and quietly missed it. The boundary is *who
  decides* — the language or the user. "An interface cannot be final" is a
  fact about PHP; "classes in `App\Legacy` are exempt" is intent and
  belongs in a selector.

  It is carried, not printed. Someone who writes "domain objects must be
  final" means the classes and is not surprised the interface beside them
  was skipped; a count on every run is noise about something they cannot
  act on, and noise teaches people to ignore output. `RuleResult` keeps the
  data for a report or a `--verbose`, and surfaces it in the one case where
  silence misleads: `judgedNothing()`, a rule that matched classes and could
  judge none.

#### `appliesTo()` does not exist

It was never one problem. It meant "excluded from the selector" in `that()`
and "constraint vacuously holds" in `should()` because a single type
occupied both positions and the method had to work out at runtime which one
it was in. Two positions with two types removes the ambiguity instead of
settling it, so the method is not built. Its two halves are answered
separately: **scope** by `Selector` plus `RuleResult::$checked`, and
**applicability** by the third `Outcome` channel above.

`matchedNothing()` and `judgedNothing()` are deliberately separate signals:
a rule that selected nothing is fixed in the `that()`, a rule that could
judge nothing in the `should()` — and each says so, naming the part of the
config that has to change rather than the stage that noticed.

The second one prints the `NotApplicableClass` reasons under it. They are
carried and not printed anywhere else on purpose, since a rule about final
classes skipping the interface beside them is nothing anyone can act on;
this is the one case that type names as worth saying, because the language
facts are the whole explanation of why the rule protects nothing.

#### Negation is a class, not a decorator

A negated check is a class named for what it does, like
`Selector\NotResideInNamespace`. There is no `Not` combinator, on either
side, and there will not be one.

On selectors a decorator would in fact work: a selector answers
`Yes|No|Unresolved` and produces neither prose nor identity, so negating it
is swapping two of three. It is rejected there for uniformity, not because
it is hard — users would otherwise learn two ways to negate depending on
which half of a rule they are writing.

On constraints it does not work at all. A satisfied constraint produces
nothing, so a decorator has no message and no `key` to build the violation
it now has to report; and `DependOnlyOnTheseNamespaces` reports one
violation per offending dependency, each on its own line, which negates to
a single violation about the class — a different shape, losing what made it
useful. Making that work needs a narrower contract with two phrasings per
constraint, composed keys, and a rule that negating `Unknown` stays
`Unknown`: a small language for saying "not", in exchange for a word.

**Which negated classes exist is decided one at a time, by someone asking.**
Full symmetry would be 14 more classes today, and every one nobody writes is
a name in autocomplete with nothing behind it. Waiting is free because the
remedy is additive: there is no registry of known checks, so a class added
in 2.1 breaks no config written for 2.0. The decorator would not have been
free that way, which is why its half of this is settled now and the
inventory is not.

One constraint on the name, learned from `NotDependOnTheseNamespaces` and
`DependOnlyOnTheseNamespaces`, which look like negations of each other and
are not: a negated class is written only when its name says without
ambiguity what it reports. When the name cannot, that is the signal the
capability is missing rather than badly named — a known limitation over an
ambiguous one.

#### Patterns

One grammar, written the way path globs already are: `*` stands for part of
a single segment and never crosses a separator, and `**`, as a whole
segment, stands for any number of segments, none included. v1 used the same
`*` for opposite things — `fnmatch` on namespaces, where it crossed `\`, and
Symfony's `Glob` on paths, where it stops at `/` — so `App\*\Domain` and
`src/*/Domain` looked alike and meant different depths. The path meaning is
the one kept because it can say both: with a `*` that crosses separators,
"exactly one level down" cannot be written at all.

`DirectoryPattern` takes this same grammar with `/` as the separator. One
grammar, two classes, because only the grammar is shared. A path is not a
name: `.` and `-` are ordinary characters in it, a leading separator is
stripped at both ends rather than at the front only, and "the thing that
contains this one" is a file's directory where for a class it is its
namespace — which is also why `NamespacePattern::contains()` has a case
`DirectoryPattern` cannot have, a class and a namespace being allowed to
share a name while a file and a directory are not. What repeats is the regex
building, the cheaper half; the day a third kind of pattern appears, that is
when the shared half is worth extracting.

The class names say directory rather than path on purpose: what the pattern
spells is a directory, `contains()` asks which directory a file sits in, and
a pattern naming a file in full is a directory nothing is written inside. A
name saying "path" invited exactly that reading.

`?` is not a wildcard. Nothing asks for it, and it is rejected rather than
read literally, so a pattern carried over from a v1 config fails when it is
built instead of quietly matching nothing.

A pattern answers one of two questions, and the rule decides which.
`matches()` is about a name: the pattern is the name, wildcards aside.
`contains()` is about a namespace: the name is declared in the namespace
written, or beneath it. A rule whose name says namespace only ever asks
`contains()`, so its argument is always read as a namespace:
`ResideInNamespace('App\Domain')` does not select the class `App\Domain`,
and `DependOnlyOnTheseNamespaces(['App\Clock'])` does not allow the class
`App\Clock`. It is not an error either: PHP lets a class and a namespace
share a name, so the string alone cannot say which was meant, and a rule is
built before anything is parsed.

It follows that `App\*` contains the classes of `App`'s sub-namespaces and
not the ones declared in `App` itself; `App` says both.

`NotDependOnTheseClasses` is the rule for what a namespace rule can no
longer express, forbidding particular classes. Our own config uses it to keep
selectors away from `Violation` and `Violations`: written as a namespace
rule, that check matches nothing and stays green. Moving the two classes
into a namespace of their own would have made it expressible too, and is
the wrong trade: forbidding a dependency on one particular class is an
ordinary thing to want, moving a class is an expensive refactoring, and a
project should not have to reshape its code to fit the tool that checks it.
It has no selector twin and no `DependOnlyOnTheseClasses`, since nothing
has asked.

`NotDependOnTheseFunctions` is the same for functions, and has a use no
namespace rule can cover at all: `dd()` and `dump()` live in the global
namespace, which has no name to forbid.

#### The rule DSL

```php
Rule::allClasses()
    ->that(new Selector\ResideInNamespace('Arkitect\Evaluate\Selector'))
    ->should(new Constraint\NotDependOnTheseClasses(['Arkitect\Evaluate\Violation*']))
    ->because('a selector decides what a rule is about and never reports anything');
```

v1's shape, with two changes. `Rule::allClasses()` returns an `AllClasses`
rather than a half-built `Rule`: the incomplete states have their own types,
and `because()` is the only way to reach a `Rule`, so a rule cannot exist
without a constraint or without a reason to give when it fails.

And there is no `andShould()`. A rule states **one** requirement, the way a
good test makes one assertion — two requirements are two rules, each with
its own reason, which is also what keeps a reason honest. Selectors
accumulate one at a time through `that()` and `andThat()`.

`except()` takes named classes out of a rule:

```php
Rule::allClasses()
    ->except('Arkitect\Parser\ClassParser')
    ->should(new Constraint\NotDependOnTheseNamespaces(['PhpParser']))
    ->because('only the parser adapter knows which library reads PHP source');
```

It exists only on `AllClasses`, before anything has narrowed the rule, which
is the only place the word can be read: after a `that()` it would be read
against whatever the selectors happen to be, and what it took away would
depend on the rule it was written in. `RuleDraft` has no `except()`, so the
ambiguous spelling does not typecheck.

It takes whole class names and nothing else — no patterns, no namespaces.
That is what makes the step verifiable rather than decorative: a pattern may
legitimately match nothing, so a pattern that excludes nothing cannot be
told apart from a typo, while a name no class in the codebase answers to is
always a mistake. Those names come back on `RuleResult::$missingExclusions`
and the report prints them beside the two other ways a rule can look like it
protects something while protecting nothing.

A class is the unit rather than a file because the rule is about classes:
`allClasses()->except('src/Foo.php')` reads across two levels, and one class
per file is the norm PSR-4 requires anyway. A file holding several classes
is named one class at a time, or by its directory.

Selectors combine with *and*, so a definite `No` from any of them settles
the class even when another came back `Unresolved`: the rule is not about
it either way, and reporting that would be noise.

`Rule` holds selectors, one constraint, a reason and the excluded names.
`RuleResult` carries `selected` and `checked` separately — they differ when
a constraint could not mean anything for some of the classes picked —
alongside the violations, the classes it could not decide about, the ones it
could not judge, and the excluded names nothing answered to.

Direct versus transitive is a `Depth` parameter on `Implement`/`Extend`,
not a second pair of classes: twin classes are the wart `#516` flags, and
they multiply as soon as negations arrive. `Depth::Transitive` is the
default because the alternative is a correctness trap — a class inheriting
an interface from its parent really does implement it. `Depth::Direct`
reads the declaration and never consults the graph, so it cannot return
`Unknown`.

`Violation` is structured data (fqcn, filePath, line, constraint, detail),
not a rendered sentence parsed back with `', but '` string matching — the
baseline keys on data, not prose (`#671`). `line` is never null, with two
named constructors for the two cases: `createAt()` takes the
`TypeReference` and points at that node's line, `create()` falls back to the
class's own declaration line.

Explicitly **not** part of this rewrite: `Not`/`And`/`Or` composable
decorators replacing the `Not*`/`IsNot*` twin classes
(`#516`/`#394`/`#395`/`#387`). A returning `evaluate()` makes them
technically possible, which is not on its own a reason. Why it is a class
on both sides, and why which ones exist is decided one at a time, is under
*Negation is a class, not a decorator* above.

Note that `DependOnlyOnTheseNamespaces` and `NotDependOnTheseNamespaces`
are *not* negations of each other — one lists what is permitted and forbids
the rest, the other lists what is forbidden and says nothing about the rest.

### 4. Config, Check and Report

```php
return Config::create(__DIR__)
    ->add($rules)
    ->withTargetPhpVersion('8.1');
```

The root is a constructor argument and everything optional is fluent, which
makes a config file show at a glance what has to be given. It is never
inferred from the working directory or from where the config file sits: a
run has to mean the same thing wherever it was started from.

`Config` is immutable, with private fields and a private constructor: each
`with*` builds a new one, and what it carries over is named rather than
copied, so a setter reads as "the same, except this". It was mutable first,
assigning one field and returning `$this`, which left the optional
properties publicly assignable — anything could reach past the setters, and
it was the only class here that mutated itself while `Selectors`,
`RuleDraft`, `Baseline` and the test doubles all returned new instances.

What had blocked it was a name: a private field forces an accessor, and
`baseline()` cannot be both the reader and the writer. The `with` prefix
settles that, and the class had already started using it:
`withoutBaseline()` was there before any of this. The price is five named
arguments per setter, paid once per method and visible at the call site as
nothing at all.

`TargetPhpVersion` is a backed enum — it always was one in disguise, a
const array of valid values and a constructor checking membership. Unset,
it defaults to the interpreter running arkitect; a PHP newer than any case
fails with a message saying to pin the version rather than guessing. The
honest trade-off of the default: the same `phparkitect.php` parses
differently depending on which PHP runs it, which is exactly the case
`#650` says to pin explicitly. `#650` also moves `target-php-version` and
the baseline path out of CLI flags into the config, leaving the CLI only
bootstrap (`--config`, `--autoload`) and one-off overrides (`--format`,
`--stop-on-failure`, `--skip-baseline`).

**Parse scope and check scope are not the same scope.** `vendor/` *must* be
parsed or inheritance cannot be resolved; it *must not* be checked, or a
config that forgets a namespace selector reports thousands of violations in
code its author cannot change. Namespace filtering via `that()` was never
enough on its own: selectors narrow what a rule is about, they are not a
substitute for knowing whose code it is.

`Config::$dependencies` is where the line is drawn: the directories holding
code the project did not write, `vendor` by default. What rules may judge is
everything parsed minus those; what names resolve against is everything
parsed. Against this repo the two differ by roughly 2,600 classes.

The two views are built side by side in `Check`, not held together by an
object. There was a `Codebase` for that and it earned nothing: `Rule::check(
array $classes, ClassGraph $graph)` already takes the classes to judge and
the graph to resolve against as separate arguments — for the unrelated
reason that a constraint cannot hold the graph as a constructor dependency —
so the pair was taken apart one call after being assembled, by its only
caller. What is declared is a `DirectoryPatterns`, a list of the
`DirectoryPattern` a selector uses, so "inside this directory" means the
same thing here as it does in a rule. That these directories hold
dependencies is said by the name `Config` gives them, not by a type.

A pattern is anchored at the root, which makes `vendor` the project's own
and not a nested one. A monorepo package's vendor, or composer-bin-plugin's,
is `Config::dependencies('vendor', 'packages/*/vendor')` — the declaration
replaces the default rather than adding to it, so the list in a config reads
as the whole answer and can be checked against the tree. The default does
not find a nested vendor on its own, and three real layouts need the
declaration: a monorepo's per-package vendor, composer-bin-plugin's
`vendor-bin/*/vendor`, and a renamed `config.vendor-dir`.

**What is not read at all** is `Config::withoutScanning()`, kept apart from
the dependencies because the two mean opposite things for inheritance: a
dependency is in the graph and not judged, an unscanned file is not in the
graph, so an ancestor declared there comes back `Unknown`. It exists for
files whose presence stops the run — a fixture that fails to parse on
purpose — and that is an intention no project file states, so it is
declared whatever a manifest could tell us. Nothing is left out by default:
`build` or `var/cache` are some projects' conventions, and skipping them
unasked would hide real code in the others.

`RepositoryParser` applies it, before reading a file, so it holds whichever
`FileRepository` is behind it. The directory is still walked.

`Command\Check` orchestrates — parse, split what is judged from what
resolves, one `check()` per rule, collect — taking the parser injected and
`Config` as its argument, and returning a `CheckResult`. It knows neither
where files come from nor where results go. `isClean()` is on the result,
because whether a run passed is not presentation.

No `ClassSet`: its job is split between the root scan,
`Config::$dependencies`, and per-rule selectors. Filtering is namespace-based
(`Selector\ResideInOneOfTheseNamespaces`). For the rare case where directory
and namespace disagree — generated code, monorepo packages, legacy trees —
the answer is `Selector\ResideInDirectory` and `Selector\NotResideInDirectory`,
which select on the file's path relative to the root. Together they are the
one thing v1's `ClassSet` could express that namespace selectors cannot:
`packages/*/src` is one rule over every package in a monorepo whatever
namespace each publishes, and `NotResideInDirectory('src/Generated')` is v1's
`excludePath()` — `that()` only narrows, so a rule about everything but one
tree cannot be written by naming the rest.

The closure-config form is removed rather than kept as an alternative:
accepting both means every tutorial shows a different shape (*one way to do
each thing*), and it removes the footgun where a `phparkitect.php` builds
`$rules` and forgets `$config->add()` — a silent green today. The
`Architecture`/`RuleBuilders` DSL is dropped too, which was already the
deprecation direction pre-2.0.

The PHPUnit integration is not carried over. v1 ships one class for it,
`PHPUnit\ArchRuleCheckerConstraintAdapter`, and three things are true of it
at once: the README and every page under `docs/` mention PHPUnit zero
times, the ergonomic part users would actually write —
`assertArchRule()`, on an `ArchRuleTestCase` base class — lives under
`tests/E2E/` and was never published, and the class extends
`PHPUnit\Framework\Constraint\Constraint` while `phpunit/phpunit` sits in
`require-dev`, so a shipped type inherits from one the package does not
depend on. Its own docblock says as much, under a
`@psalm-suppress UndefinedClass`.

So what would be ported is an undocumented surface whose usable half is
missing and whose base class may not exist at runtime. A rule asserted in a
test suite is `Rule::check()` against a parsed set, which this codebase does
in 43 places; the day someone asks for the assertion wrapper, it is a few
lines over a contract that no longer needs a suppression to compile.

**Migration policy**: 2.0 is a hard break. No compatibility shim for
third-party expression authors and no soft-deprecation window within 2.0 —
the contract changes (`Expression` split into `Selector` and `Constraint`,
`evaluate()`'s signature) are what a shim cannot paper over. v1 keeps being
maintained in parallel.

#### Report

Rewritten from scratch — unlike the analyzer it holds no accumulated
bug-fix knowledge worth preserving. `Report` is the interface, `TextReport`
the adapter for a human at a terminal.

Designed around *when* the output is read: in CI only when it fails and
often only the last lines; locally over and over while fixing; and on first
adoption as a wall of hundreds of violations. So the failing run is what
the format is for, and a clean run is one line.

```
✗ selectors should not know how parsing works
    Evaluate/Selector/Extend.php:22   depends on Arkitect\Parser\Fqcn
    Evaluate/Selector/IsA.php:21      depends on Arkitect\Parser\Fqcn

! could not check 1 class, each inheriting from one that was not among
  the files read — usually because vendor/ is outside the analysed root
    src/Api/Controller.php:10   cannot be checked against App\Contract

! "everything is final" matched 2 classes its should() cannot apply to
    src/Repo.php:3    an interface cannot be final
    src/Store.php:3   an abstract class cannot be final

! "a rule about a namespace that does not exist" matched no classes

49 classes, 4 rules, 9 violations in 1 rule
```

- **The reason an unresolved class is unresolved is said once**, in the
  head, because it is the same answer every time — it is what the type
  means, not something an instance carries. `UnresolvedClass::REASON` holds
  it, and the GitLab report puts it on every entry instead, since one entry
  is read on its own. What stays on the line is the part that varies, the
  target the class could not be checked against.
- **`file:line` leads every line**, because that is the part terminals and
  IDEs turn into a link — the detail that most changes how this feels
  locally. Paths are relative to the root, which is why the root being the
  project root matters: scanning `src/` directly yields
  `Evaluate/Selector/Extend.php`, which does not resolve from the project
  root and is not clickable.
- **Violations group under the rule's `because()`**, read once instead of
  repeated on every line as in v1. No new DSL clause was needed; the text
  was already there.
- **The class name is not repeated.** The first draft had it; running the
  report against real code rather than a mock killed it immediately, since
  with real paths the FQCN was two thirds of the line and said only what
  `file:line` already said.
- **Rules that pass are not printed.** Ten green lines hide the two red
  ones; the summary says how many ran. A `--verbose` can list them.
- **Deterministic order** (file, then line), so two runs over the same code
  produce identical bytes. The baseline will depend on it.
- **Everything is printed, never truncated** — hiding violations to keep the
  output short is the baseline's job, not the formatter's.
- **A rule that matched zero classes, or a config with zero rules, must not
  report success.** Checking nothing and finding nothing have to look
  different.

Exit codes: `0` clean, `1` for violations *and* for anything left unchecked
(unresolved classes, unparsable files), `2` for a usage error such as a
root that is not a directory. One code for both failure kinds on purpose: a
run that could not check part of the project has not passed, and splitting
them would be a distinction CI cannot act on differently.

##### The machine-readable format

Two formats, `--format=text` and `--format=gitlab`, and an unknown name is
a usage error rather than an empty report.

`GitlabReport` writes GitLab's Code Quality report: one JSON array, the
CodeClimate format reduced to the fields GitLab reads. It is named for
GitLab because that is what it is. v1 also shipped a `json` format, a
home-grown shape nested by class with a total, advertised in the README as
suitable for GitHub Actions and SonarQube — while omitting the file path
entirely, so a consumer could not locate a single violation. That one is
not carried over, and the name is not reused: GitHub reads SARIF for code
scanning and workflow commands for inline annotations, so a `json` format
would send someone there away with a file nothing reads. The tools that
serve both CIs ship two formats rather than one. A `github` format is a
third thing, the day someone asks for it.

Three choices the format forces, which the text report never had to make:

- **`check_name` is the constraint's class name**, naming the check and
  never the finding, so it is the same string across every occurrence and
  GitLab can filter by it. v1 built it from the class plus the kebab-cased
  message, which named the finding instead and changed whenever the wording
  did.
- **`fingerprint` carries `Violation::identity()`** — the class, the
  constraint, and what the violation was about. GitLab groups findings by
  it across commits, which is the same notion the baseline keys on, so it is
  defined once on `Violation` and used by both. Not the message, which is
  prose; not the line, which moves whenever anything above it does.
- **One severity for every entry.** The tool makes one judgement,
  `isClean()`, and a scale it does not have would be invented here.

Parsing errors and unresolved classes are entries too. They make the run
exit non-zero, so a report leaving them out would show a clean merge request
for a failed run — and `location.path` is the one thing a reviewer needs to
act on them.

#### Baseline

The violations a project has decided to live with, so arkitect can be
adopted without fixing everything first. What decides whether it is any
good is what identifies a violation across runs, and v1 answers that twice
badly: it keys on the line number — so much so that it ships an opt-in
setting to ignore line numbers, a trap you have to learn about before you
can turn it off — and on the rendered error string.

Identity here is the class, the constraint, and the constraint's own `key`:
the name the violation is about beyond the class — the forbidden
dependency, the interface not implemented, the namespace expected. It comes
from the rule's parameters and never from the message, so rewording a
message cannot invalidate a baseline in the wild. `Violation::createAt()`
fills it from the `TypeReference` it already had.

An identity is **counted**, not just recorded. A class referencing a
forbidden name three times has three violations with one identity, and a
baseline that only knew the identity would cover the fourth added next
month. Each entry accepts one occurrence, written as a repeated line in the
file rather than a `count` field, so a diff still reads one violation per
line. Which of several identical violations counts as the new one is
arbitrary; how many are new is not.

**Everything stored is compared**, which is what keeps the file honest: no
line, no path, no message, nothing that can go stale without meaning
anything. Entries are sorted, since the file is committed and read in
diffs.

Two commands, both running the check with any existing baseline ignored —
reading the current one would hide from them exactly the violations they
exist to record. They differ in what they do next, which is why both exist:
`generate-baseline` accepts what is there now and replaces the file;
`prune-baseline` only ever shrinks, keeping the entries that still match
something, so a violation introduced since is left to fail rather than
quietly accepted. Without pruning, a baseline keeps permission for work
already done and nobody notices.

A configured path that holds no baseline stops the run rather than
proceeding with an empty one, which would report every known violation as
though it were new. So does a write that could not land: being told the
violations were accepted while the file was never written is the same
failure one step earlier.

With nothing declared, `generate-baseline` writes to
`Config::DEFAULT_BASELINE` and `check` uses a file sitting there, so the
adoption path is two commands and no config edit. The asymmetry is the
point: a path someone named must exist, a name we guessed need not.
`--skip-baseline` ignores either. The lookup is in `Console` rather than in
a command, because "a file at the conventional place" is a fact about the
filesystem, and a caller using the commands directly says what it wants.

`check` says how many violations in the baseline look fixed and names
`prune-baseline`. It reports what the count means rather than how it was
arrived at — "matched nothing" is how the baseline found out — and hedges
with *look*, since what is known is that the violation no longer occurs:
the rule may have changed, or the file may be gone.

The command it names is the one that was just run — `argv[0]` as it was
typed, plus `--config` when it was given — so it can be copied out of the
output and run. A hardcoded name is wrong for three of the four ways
arkitect is installed, and dropping a `--config` the run needed produces a
suggestion that fails. `TextReport` takes it as a constructor argument,
which is also why the report knowing how it was invoked is not a layering
problem: it is the adapter for a terminal, and that is terminal knowledge.
v1 instead hardcodes its own binary name and appends the baseline filename
when it is not the default; here the filename is in the config the
suggestion already carries.
The count is only knowable there — each match takes its entry out, so what
is left over at the end is permission for work already done — and nobody
runs a command they have never heard of. It is a line, not a failure: the
code is fine, the file is behind. The machine-readable report leaves it
out, since it is housekeeping rather than a finding about the code.

#### The CLI

`bin/arkitect`, with `Cli\Console` as the driving adapter: it translates
argv and a config file into a run, and a `CheckResult` back into text. It
holds no decision of its own, and it is the composition root — everything
concrete is built there. A rule in `phparkitect.php` keeps that honest: nothing
outside `Arkitect\Cli` may depend on it.

The CLI is not a port. The port on the driving side is the commands' own
API, and an interface between them and their only caller would be ceremony.

**No console library.** `getopt()` looks like the middle ground and is
unusable: it stops at the first non-option argument, so
`arkitect check --config=x` returns no options at all, silently. That
leaves a dependency or thirty lines, and thirty lines is what three
commands and two flags need — arkitect keeps a single production
dependency. Two behaviours come from writing it: one accepted spelling
rather than four synonyms, and an unknown flag is an error rather than an
option quietly ignored, since a mistyped `--skpi-baseline` should not run
something other than what was asked.

Surface: `check` (the default), `generate-baseline`, `prune-baseline`;
`--config=`, `--format=`, `--skip-baseline`, `--help`.
`--stop-on-failure` is pointless with a report that prints everything and a
baseline that hides what you accepted, and `--autoload` waits until
something needs it.

Two of v1's ways to point at a baseline are gone, and together: `check
--use-baseline=PATH`, and the optional path after `generate-baseline` and
`prune-baseline`. v1 needs them as a pair — the argument writes a baseline
somewhere unusual and the option is how a later `check` finds it again.
Keep only the argument and it writes a file nothing will read; keep only the
option and there is no way to make the file. So either both come over or
neither does, and neither is the answer: between a path in the config and
the conventional name, every project already has one spelling, and a third
and fourth would be two more ways to say the same thing in a tool whose
stated aim is one way to do each thing. Someone whose baseline lives
somewhere unusual writes it in the config, which is the file that says what
the run is about.

Loading `phparkitect.php` is `require` of a user file that returns a
`Config` — arbitrary code execution, and inherently "how the user talks to
us", so it lives on the driving side rather than behind a port. `Console`
is tested against a real directory and a real config file, the way the
filesystem adapter is.

## Ports and adapters, arrived at rather than adopted

`FileRepository` was pulled out first on its own merits: testing the parser
meant real temp directories and `mkdir`/`chmod`/`rmdir` per test. This was
explicitly *not* meant to be a general hexagonal posture. It became one
anyway, one seam at a time, each for a reason of its own:

- **`FileRepository`** — so parsing is testable without disk.
  `FilesystemFileRepository` is the production adapter, with a small suite
  against real I/O so the abstraction itself is not unverified;
  `InMemoryFileRepository` (test-only) is what lets `CheckTest` run every
  stage together in memory.
- **`ProjectParser`** — the port `Check` depends on, with `RepositoryParser`
  reading a `FileRepository` and `ClassParser` parsing one file. The cache
  planned in stage 1 is a decorator on this interface; that is what the port
  is for, more than swappability nobody wants.
- **`ClassGraph`** — the questions rules ask, separated from
  `ParsedClassGraph`. Not for a second implementation: the class reached for
  reflection through `InternalClasses`, so a runtime call was sitting in
  what was being called domain.
- **`Report`** — how results leave. A machine-readable format is a known
  requirement, which is what makes the interface more than speculation.

What this is *not*: a `Domain/` directory. The tree groups by component
(`Parser`, `Resolve`, `Evaluate`, `Report`), and layering it as well would
put two organizing principles in one tree while nesting every name a level
deeper. The boundary such a directory would document is already *checked*
by rules in `phparkitect.php`, which a directory cannot do.

`Command/` holds `Check`, `GenerateBaseline` and `PruneBaseline`, singular
like `Constraint/` and `Selector/` beside it.

## Names: one spelling, enforced by `Fqcn`

Every class name is fully qualified with no leading separator. Not a style
preference: `ClassGraph` indexes classes by this exact string, so accepting
both `App\Foo` and `\App\Foo` would silently make them two unrelated types,
and a rule about one would match nothing.

The form is not really a choice either — it is what php-parser's
`toString()` returns, what a class's own `namespacedName` gives, and what
`Foo::class` evaluates to, which is how people write names in rules. The
leading `\` belongs to source syntax, not to the name as a value.

`Fqcn` holds the rule in one place and **normalizes rather than rejects** a
leading separator, since the two name the same class beyond ambiguity and
the first is what people write when copying from code. Exactly one
separator is stripped, so `\\App\Foo` still fails: that is not a name
anyone meant. `TypeReference` also requires `line >= 1`, because php-parser
answers `-1` for a node with no position and that value would otherwise
reach a violation reported at `src/Foo.php:-1`.

`Fqcn` is used by `TypeReference`, by `ParsedClass` (whose `shortName()`
and `namespaceName()` derive from it), and by every constraint and selector
taking a target name. `NamespacePattern` normalizes its own string the same way
without being one, since it carries wildcards, and uses `Fqcn` only to find
the namespace of the name it is asked about.

**Case is part of the spelling.** PHP ignores it in the names of classes,
functions and namespaces; rules do not: a name in a config is written as it
is declared. One mode for every pattern, `HaveNameMatching` included, where
`*Controller` must not accept `Ordercontroller`. Two lookups do ignore case,
because they establish what the code refers to rather than compare it with a
rule: `DeclaredFunctions`, and the runtime behind `InternalClasses` and
`InternalFunctions`.

The cost is a silent miss: PHP runs `DD()`, and a rule forbidding `dd` does
not see it. Functions are the realistic case, since a class in the wrong
case usually fails to autoload where file names are case-sensitive. Of
22,811 dependencies in `vendor/` on names declared there, none differs in
case from its declaration. Warning about near misses from inside the
constraints would take a fourth channel in `Outcome` for that. If someone
does hit it, the cheaper answer is one check per run, beside
`DuplicateClasses`, comparing the names the project uses with the ones
declared.

## Traps found by building it

The parts that cost real time to discover, and would be rediscovered the
same way by anyone starting over.

- **Internal classes make everything unanswerable.** Before the inference
  in stage 2, every class descending from `\RuntimeException` — every
  custom exception in every project — answered `Unknown` for every query.
  A rule that treats `Unknown` as a violation then fires on ordinary code.
- **A pattern must mean one thing.** v1 gave wildcard patterns to `fnmatch`
  against the whole name and dropped the "anything beneath it" half that
  wildcard-free patterns get, so `App\*\Domain` silently matched nothing;
  and its `*` crossed namespace separators while the same `*` in a path did
  not. Here there is one grammar, the rule chooses between a name and a
  namespace, and a pattern is validated when constructed rather than
  halfway through a run.
- **A leading separator fails in the worst direction.**
  `IsA('\App\Contract')` matched nothing stored, so every class in a
  codebase that satisfied the rule was reported as violating it;
  `ResideInNamespace('\App\Domain')` merely selected nothing.
- **php-parser answers `-1`** when a node has no position, and nothing
  stopped that reaching a report as `src/Foo.php:-1`.
- **Enums are final** but cannot say so, and recording the keyword's absence
  made every "must be final" rule report an enum nobody can fix.
- **v1 allowed more than it looked.** In `DependOnlyOnTheseNamespaces` it
  skipped a dependency whenever the class sat anywhere beneath the
  dependency's namespace, silently permitting every parent namespace. Here
  only the class's own namespace is implicit.
- **`that()` only narrows**, so for a while "everything except
  `Arkitect\Parser`" could not be said and the rule about php-parser listed
  the other namespaces by hand — a list that goes quietly out of date the
  moment a component is added. `Selector\NotResideInNamespace` says it
  properly, and covers 98 classes where the list covered four namespaces
  somebody remembered.
- **v1's `except()` took patterns**, matched with `residesInOneOf()`, which
  tries the FQCN and then every namespace enclosing it. So one argument
  could mean a class, a namespace or a wildcard, and the three cases were
  indistinguishable in the config and in the output. Here it takes whole
  class names, which is what lets a name matching nothing be reported
  instead of silently excluding nothing.

Two habits came out of these, both cheap and both in `CLAUDE.md`: check a
rule against real input before enforcing it — the name and line rules were
validated against 26,680 type references and 2,620 FQCNs from this repo's
own `vendor/` — and invert an architecture rule to watch it fail before
trusting that it passes.

## Non-negotiables

The handful that must survive any reshaping. Everything else above is
explained where it belongs.

- Parsing makes zero runtime calls, so its output is identical everywhere
  and can be cached. Asking whether a class or function is internal is the
  one scoped exception and lives outside parsing. Internal means internal to the PHP running
  arkitect, extensions included: that is the definition, not a defect.
- Inheritance resolves over parsed data, never over reflection — except the
  narrow "is this internal", which parsed data cannot answer at all.
- "Could not determine" is never a violation, and never silent.
- Every violation carries `file:line`.
- Checking nothing and finding nothing must look different.
- `vendor/` is parsed and not checked.
- Multi-value constructors take `array` and not a splat **in the classes a
  user writes in a config** (`#599`) — that is where v1's inconsistency
  lives, and where a second argument would otherwise be blocked, as
  `Implement(string $target, Depth $depth)` shows. Internal collections use
  typed variadics instead, so PHP checks the element type rather than a
  `list<X>` docblock and a hand-written loop.
- 2.0 requires PHP `^8.5` to run, independent of `TargetPhpVersion`
  (8.0–8.5), which is what the *analysed* project targets — the same
  distinction PHPStan, Psalm and Rector make.

## Open — not decided, do not treat as settled

- **Multi-root / monorepo**: `ResideInDirectory` is built and covers selecting
  per package, and `Config::$dependencies` takes `packages/*/vendor` for the
  per-package dependencies. Still parked: whether anything needs more than
  one root for the scan itself; finding a nested vendor rather than waiting
  to be told about it is one of the project-structure port's questions. Not
  to be answered by reintroducing `ClassSet`-like roots.
- **A port for project structure**: three questions a project's own files
  could answer are one port — where `vendor` is when `config.vendor-dir`
  moves it, which nested directories are separate projects with their own,
  and which hold code this project did not write — with
  `DirectoryPatterns` as what it returns. Composer is an adapter and not
  the port itself, because a tree laid out by hand asks the same question.
  `withDependencies()` is then the explicit adapter, which leaves configured
  and deduced as one feature with a precedence instead of two features.
  Not to be answered by widening `FileRepository`: its `.php` filter is what
  makes it mean the source to parse, and every consumer would have to filter
  again. It buys no less work either, since nested manifests are still found
  by walking — only the walk behind the boundary that owns it. Prior art:
  Composer builds its classmap from declared `autoload` rules, one file per
  name; PHPStan looks a name up on demand, in its configured paths and then
  through the autoload rules of `composer.json` and `installed.json`.
- **Cache storage and invalidation**: project-local directory versus system
  cache dir; whether `vendor`'s cache invalidates as a block on
  `composer.lock` rather than per file.

## Working on this branch

`make test`, `make lint`, `make fix`, `make run`. There is no
`phpunit.xml`, so the suite path has to be passed — which is what the
Makefile is for. `CLAUDE.md` carries the conventions that outlive this
document.

`phparkitect.php` is arkitect's own config, and `make run` checks it through
`bin/arkitect` like any other project's: the stage ordering, that nothing under
`Evaluate\Selector` references `Violation`, and the two hexagon boundaries
— no knowledge of which library reads PHP source, none of who prints
results. Each was verified to fail when inverted, reporting violations by
the dozen, because a rule that passes proves nothing until it has been
seen to bite.

## PoC exit criteria

Set before writing implementation code, so the PoC has a defined end rather
than expanding into "the whole 2.0".

1. **Met for the parser.** v1's parser suite runs against v2 in
   `EdgeCasesFromV1Test` (45 cases, green), each either matching v1 or
   asserting a deliberate divergence. The E2E fixtures were not ported;
   recover from `main` if a gap surfaces there.
2. **Met.** The state leak is fixed structurally, with a regression test.
3. **Met.** `ClassGraph` answers from the parsed set, with the one scoped
   exception above: no `is_a()`, no autoloading, and reflection only for
   "is this name internal". Verified against this repo's own `vendor/` — a
   real two-hop `extends` chain resolves, and a target reachable only
   through an unparsed user-defined class comes back `Unknown` rather than
   a guessed `No`.
4. **Ongoing, not a checkbox.** The result reads as well-organized on
   review: no mutable shared state standing in for return values, clear
   separation between components. Qualitative, and the primary bar given
   that performance is deferred.

## Left before 2.0

The design above is settled; what is left is surface. Nothing in this list is
a design question — those are under `## Open`.

**Documentation is the merge blocker.** `README.md` is the branch's, for
whoever opens it, and it carries the CLI, the config and the rule surface
— `except()`, `ResideInDirectory` and `--format=gitlab` among them. None of
that is yet where a user of 2.0 would look: `docs/rules.md` as a reference,
a migration guide from 1.x — begun as the 2.0.0 section of `UPGRADE.md`,
which so far covers only new dependencies — and a `README.md` that is the
tool's.

**Surface still to build**: the negated twin of each constraint, one at a
time by request rather than in a sweep (`#### Negation is a class, not a
decorator`); the phar build; `init`; a `Progress` for long runs; the E2E
fixtures recovered from `main`; and a measurement of performance, deferred
but not dropped.

`debug:expression` is not among them. It took a constraint's class name and
its constructor arguments as strings, so running it meant knowing the inside
of the tool; and what it printed — the classes a constraint does not flag —
is what a selector answers in 2.0. It waits for someone to ask for it, and
for a shape that is not that one.

**Seen and left alone**, each small enough to pick up in passing:

- `Cli\Console` does not inflect plurals: "dropped 1 entries", "accepted 1
  violations". `TextReport::plural()` already does it, but is private to the
  report.
- The GitLab artifact can carry byte-identical entries when a type is
  referenced twice on one line (`function load(Db $db): Db`). GitLab groups
  by fingerprint, and the two reports have to agree on the count, so they
  are not deduplicated.
- Making the dependency-directory default *find* a nested `vendor/` — the
  open question above — is blocked mechanically as well: it needs
  `composer.json`, which `FileRepository::files()` cannot reach, because it
  filters to `.php`. Widening that port is a hexagon change.
