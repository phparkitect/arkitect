# There is no generic JSON report

## Context

CI tools show violations next to the code, and each reads a format of its own. 1.x
has a `json` format of its own design, recommended for GitHub Actions and
SonarQube, that does not include the path of the file.

## Decision

A machine-readable format is made for a tool that reads it, and is named after that
tool. There is one, `--format=gitlab`, for GitLab's Code Quality report.

It also lists the files that could not be parsed, the classes that could not be
checked, and, at the first line of the config file, the rules that matched no class
or a config with no rules. They make the run fail, so leaving them out would show nothing wrong next
to a failed job.

## Rejected alternatives

**A `json` format.** The name promises something any tool can read. GitHub, for
one, reads SARIF and its own workflow commands, so it would be a file nothing reads.

**`json` as the name of the GitLab format.** Someone on GitHub would choose it and
get a file that is ignored without a word.

**Different severities.** Arkitect only says whether the run passed, and a scale
would be made up.

## Consequences

- Support for GitHub is a third format, to add when someone asks for it.
