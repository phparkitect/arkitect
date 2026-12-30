# Architecture decisions

Each file is a decision in force and the reasons for it. When a decision
changes, its file is updated in the same pull request that changes the
behaviour, and what was chosen before joins the rejected alternatives. The
history is in git.

A decision belongs here when someone could reasonably reopen it and the code
does not show why it was made.

- [Negated checks](negated-checks.md): a negated check is a class of its own,
  there is no `Not`
- [Namespace separator](namespace-separator.md): a namespace ends with `\`, a
  class or function name does not
- [Wildcards](wildcards.md): `*` stays within one segment, `**` stands for any
  number of them, in namespaces and directories alike
- [Selectors and constraints](selectors-and-constraints.md): what a rule is
  about and what it requires are two types, even when they share a name
- [Undecidable classes](undecidable-classes.md): a class that could not be
  checked is not a violation, and the run does not pass
