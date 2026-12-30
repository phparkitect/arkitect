# Clean Architecture with PHPArkitect

PHPArkitect is a natural fit for enforcing the dependency rule of [Clean Architecture](https://blog.cleancoder.com/uncle-bob/2012/08/13/the-clean-architecture.html): dependencies point inward, and the domain knows nothing about the outer layers.

A common layering is:

- `App\Domain` — entities, value objects, domain services and repository interfaces
- `App\Application` — use cases / command and query handlers
- `App\Infrastructure` — persistence, HTTP clients, messaging and other adapters
- `App\Presentation` — controllers, console commands and presenters

The exact folder names are up to you. What matters is the direction of dependencies.

## Enforcing the layers

A `phparkitect.php` configuration can keep the inner layers independent:

```php
<?php
declare(strict_types=1);

use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotHaveDependencyOutsideNamespace;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\Rule;

return static function (Config $config): void {
    $classSet = ClassSet::fromDir(__DIR__.'/src');

    // The domain must not depend on any outer layer.
    $rules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('App\Domain'))
        ->should(new NotHaveDependencyOutsideNamespace('App\Domain', ['Ramsey\Uuid']))
        ->because('the domain must not depend on application or infrastructure');

    // Application may use the domain, but not infrastructure or presentation.
    $rules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('App\Application'))
        ->should(new NotDependsOnTheseNamespaces(['App\Infrastructure', 'App\Presentation']))
        ->because('the application layer must not depend on outer layers');

    // Infrastructure adapts outer concerns to the inner layers.
    $rules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('App\Infrastructure'))
        ->should(new NotDependsOnTheseNamespaces(['App\Presentation']))
        ->because('infrastructure must not depend on presentation');

    $config->add($classSet, ...$rules);
};
```

The `because()` messages are shown in violation output, so they double as documentation for the next person who edits the code.

## Modular monoliths and feature grouping

You do not have to choose between layers and features. In a modular monolith, apply the same rules per module with wildcard namespaces:

```php
$rules[] = Rule::allClasses()
    ->that(new ResideInOneOfTheseNamespaces('App\*\Domain'))
    ->should(new NotHaveDependencyOutsideNamespace('App\*\Domain'))
    ->because('each module domain must stay independent');
```

Wildcards match whole namespace segments, so `App\*\Domain` covers every module's domain namespace. Rules grouped by feature (for example, one file or section per bounded context) are still fine; the layer rules above describe the dependency direction inside each feature. Start with the dependency rules that catch the mistakes you care about most, and keep the list small enough to read.
