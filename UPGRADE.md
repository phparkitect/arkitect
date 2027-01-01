# Upgrade guide

This document lists the **breaking changes** you need to address when upgrading
PHPArkitect, ordered from the most recent version to the oldest.

> If a release is **not** listed here, it contains no breaking changes and you
> can upgrade to it without modifying your configuration.

## 2.0.0

> Not released yet: this section is incomplete.

### Called functions and static properties are now dependencies

A class now depends on the functions it calls and on the classes whose static
properties it uses, so a rule that passed on 1.x can report new violations:

```php
namespace App\Domain;

final class Order
{
    public function total(): int
    {
        connect(config('db'));        // now reported: connect(), config()
        \App\Infra\Db::$connection;   // now reported: App\Infra\Db
        return \strlen('abc');        // allowed, as every function of PHP itself
    }
}
```

`DependOnlyOnTheseNamespaces` always allows the functions compiled into the PHP
running PHPArkitect, extensions included. Any other function in the global
namespace is reported, helpers such as Laravel's `config()` among them, and
there is no namespace to list that would allow it. Remove the call, or accept
the existing ones with `generate-baseline`.

To forbid particular functions there is a new constraint:

```php
Rule::allClasses()
    ->that(new Selector\ResideInNamespace('App\\'))
    ->should(new Constraint\NotDependOnTheseFunctions(['dd', 'dump']))
    ->because('debug code must not reach production');
```

### Namespaces are written with a separator at the end

PHP lets a class and a namespace share a name, so a rule now says which one it
means: a namespace ends with `\`, a class or function name does not. Inside
quotes PHP needs that last separator doubled:

```diff
- new ResideInOneOfTheseNamespaces('App\Domain', 'App\Application')
+ new Selector\ResideInOneOfTheseNamespaces(['App\Domain\\', 'App\Application\\'])
```

A namespace without it, or a class name with it, is an error when the config is
loaded. To forbid particular classes rather than a namespace, use
`NotDependOnTheseClasses`.

### `HaveAttribute` looks only at the class itself

An attribute on a method, a property or any other member no longer counts:

```php
final class UserController
{
    #[Deprecated]
    public function show(): void {}
}
```

`HaveAttribute('Deprecated')` was true of this class on 1.x, and is not any more.
The attribute is also given as a full class name, without wildcards.

### `ContainDocBlockLike` is now `HaveAnnotation`

It looks for one annotation instead of a piece of text, and only in the docblock
of the class, not in those of its members:

```diff
- new ContainDocBlockLike('@psalm-immutable')
+ new Constraint\HaveAnnotation('@psalm-immutable')
```

The name has to match exactly, and what follows it is ignored. An annotation that
names a class, such as `@ORM\Entity`, cannot be checked. `HaveAnnotation` is not
available in `that()`.

`NotContainDocBlockLike` is gone. To forbid a class that docblocks mention, as in
`@throws \Exception`, use `NotDependOnTheseClasses`.

### `HaveTrait` also counts inherited traits

A trait used by a parent class, or by another trait, now counts:

```php
abstract class FeatureTestCase
{
    use DatabaseTransactions;
}

final class CheckoutTest extends FeatureTestCase {}
```

`HaveTrait` with `DatabaseTransactions` reported `CheckoutTest` on 1.x, and does
not any more. To look only at what the class itself declares, pass
`Depth::Direct`:

```php
new Constraint\HaveTrait('Illuminate\Foundation\Testing\DatabaseTransactions', Constraint\Depth::Direct)
```

The trait is also given as a full class name, without wildcards.

### A rule that matches no class fails the run

So does a config with no rules. Both exit `1`, because nothing was checked. Fix
the `that()` of the rule, or remove the rule: there is no option to allow it.

### Classes a `should()` cannot apply to are reported

An interface cannot be final, and neither can an abstract class. A rule asking for
final classes skips them, and now lists them in a warning that does not fail the run.
To remove it, say which classes the rule is about:

```php
Rule::allClasses()
    ->that(new Selector\ResideInNamespace('App\Domain\\'))
    ->andThat(new Selector\IsClass())
    ->andThat(new Selector\IsNotAbstract())
    ->should(new Constraint\IsFinal())
    ->because('the domain is final');
```

When a rule cannot apply to any of the classes it selects, the run exits `1`.
`IsAbstract`, `IsReadonly` and `HaveTrait` work the same way.

### `init` has no `--dest-dir`

It writes `phparkitect.php` in the current directory. The rule in it is made from
the `composer.json` found there, so run it in the root of the project.

## 1.3.0

### `--ignore-baseline-linenumbers` is deprecated

Baseline matching no longer depends on line numbers: a violation is identified
by its class and by what it reports, so an edit above the offending line does
not reopen a known violation, and two violations of the same rule in the same
class stay distinct. The option that used to select this behaviour has no
effect and prints a deprecation notice, both from the CLI and from
`phparkitect.php`:

```diff
- phparkitect check --ignore-baseline-linenumbers
+ phparkitect check

- $config->ignoreBaselineLinenumbers(true);
+ $config;
```

It will be removed in the next major version.

`generate-baseline` now always writes line numbers — the option no longer
strips them. **Existing baselines keep working and need no regeneration**,
whether or not they store line numbers, and `prune-baseline` still preserves
the format it finds.

### `check --generate-baseline` is now the `generate-baseline` command

Generating a baseline was an action disguised as a `check` option: it ran a
different flow, printed no violations and always exited successfully. It is now
a dedicated command:

```diff
- phparkitect check --generate-baseline
+ phparkitect generate-baseline

- phparkitect check --generate-baseline my-baseline.json
+ phparkitect generate-baseline my-baseline.json
```

The optional filename is now an argument (still defaulting to
`phparkitect-baseline.json`), and the command accepts the same `--config`,
`--target-php-version` and `--autoload` options as before. The check-only options that never affected generation
(`--stop-on-failure`, `--format`, `--use-baseline`, `--skip-baseline`) are no
longer accepted.

`check --generate-baseline` is kept as a failing stub that points to the new
command, so an old CI invocation fails loudly with a migration hint instead of
silently doing nothing.

## 1.0.0

### PHP 7 support dropped

The minimum supported PHP version is now **8.0**. If you are still on PHP 7.x,
stay on the `0.8.x` line.

### `--autoload` is mandatory when running as a Phar

When running the Phar, you must now pass the autoload file explicitly:

```diff
- php phparkitect.phar check
+ php phparkitect.phar check --autoload vendor/autoload.php
```

### `*` in `excludePath()` no longer crosses directory separators

`ClassSet::excludePath()` was reworked so that `*` matches within a single
directory segment. Use the new `**` wildcard to restore the previous greedy
behaviour that matched across any number of directory levels:

```diff
- $set->excludePath('src/*/Test.php');   // used to match src/A/B/C/Test.php
+ $set->excludePath('src/**/Test.php');  // matches at any depth
```

Most simple patterns (`Tests/*`, `*Test.php`) are unaffected, because they are
consumed as a substring match.

### User-defined classes in the global namespace are now evaluated

**PHP core classes are now auto-excluded** from dependency checks via reflection
(`isInternal()`) — you **no longer need to list** `\Exception`, `\DateTime`,
`MongoDB\Driver\Manager`, etc. in your rules.

As a consequence, the previous "skip everything in the root namespace" shortcut
in `DependsOnlyOnTheseNamespaces` and `NotDependsOnTheseNamespaces` was removed.
**User-defined** classes in the global namespace are now evaluated against your
rules — they used to be silently skipped.

### Docker image no longer published

The PHPArkitect Docker image is no longer published. Existing tags on Docker Hub
remain available, but no new ones will be pushed. Use Composer or the released
Phar instead.

## 0.6.0

### `DependsOnlyOnTheseNamespaces` and `NotDependsOnTheseNamespaces` take an array

These two expressions no longer accept a variadic list of namespaces; pass an
array instead:

```diff
- new DependsOnlyOnTheseNamespaces('App\Domain', 'App\Infrastructure')
+ new DependsOnlyOnTheseNamespaces(['App\Domain', 'App\Infrastructure'])

- new NotDependsOnTheseNamespaces('App\Domain', 'App\Infrastructure')
+ new NotDependsOnTheseNamespaces(['App\Domain', 'App\Infrastructure'])
```
