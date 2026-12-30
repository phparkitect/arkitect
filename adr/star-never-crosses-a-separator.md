# `*` never crosses a separator

## Context

Rules accept patterns for namespaces, for class and function names, and for
directories. In 1.x the same `*` meant different things: in a namespace it
crossed separators, in a path it stopped at them, so `App\*\Domain` and
`src/*/Domain` looked alike and reached different depths.

## Decision

There is one grammar everywhere, the one path globs already use:

- `*` stands for part of a single segment and never crosses a separator
- `**`, written as a whole segment, stands for any number of segments, none
  included

| Pattern | `App\Domain\` | `App\Sales\Domain\` | `App\Sales\Eu\Domain\` |
|---|---|---|---|
| `App\*\Domain\` | no | yes | no |
| `App\**\Domain\` | yes | yes | yes |

Nothing else is a wildcard. An invalid pattern is an error when the config is
loaded, not halfway through a run.

A pattern for a namespace or a directory also covers everything beneath what it
matches, with or without wildcards. So `App\*\` contains the classes of `App`'s
sub-namespaces, however deep, and not the ones declared in `App` itself; `App\`
contains both.

## Rejected alternatives

**`*` that crosses separators.** "Exactly one level down" could not be written at
all, while with `**` both meanings can.

**`?` for a single character.** Nothing needs it. It is an error rather than an
ordinary character, so a pattern carried over from 1.x fails instead of quietly
matching nothing.

**Exact depth for patterns with wildcards.** In 1.x a pattern with a wildcard did
not cover what was beneath it, while one without did, so adding a `*` changed two
things at once.

## Consequences

- A 1.x pattern that relied on `*` crossing separators has to be written with
  `**`.
