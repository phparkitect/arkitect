# The config says what to check

## Context

In 1.x many settings can be given both in `phparkitect.php` and on the command
line, so two runs of the same project can mean different things.

## Decision

What a run is about is in `phparkitect.php` only: the root, the rules, the target
PHP version, the dependencies, the path of the baseline. The command line says how
to run it: `--config`, `--format`, `--skip-baseline`.

The root is a required argument, `Config::create(__DIR__)`. The file returns the
`Config`.

## Rejected alternatives

**The same setting in both places.** Teams end up repeating options in every CI
script, and the two drift apart.

**The root taken from the working directory or from where the config is.** The same
command would check different things depending on where it is run.

**`--use-baseline=PATH`, and a path after `generate-baseline`.** One writes a file
that only the other can find. A baseline in an unusual place is written in the
config, and one in the usual place needs nothing.

**The 1.x form, a closure that receives the config.** It is a second way to write
the same file, and forgetting `$config->add()` gave a green run that checked
nothing.

## Consequences

- The file has to end by returning the `Config`, which is an unusual thing to ask of
  whoever writes it. No better way has been found so far.
- Without `withTargetPhpVersion()` the target is the PHP running arkitect, so the
  same config can parse differently on two machines. A project where that matters
  sets it.
