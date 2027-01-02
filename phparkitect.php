<?php

declare(strict_types=1);

use Arkitect\Config;
use Arkitect\Evaluate\Constraint;
use Arkitect\Evaluate\Rule;
use Arkitect\Evaluate\Selector;

return Config::create(__DIR__)
    ->withDependencies(['vendor', 'tools'])
    // a git worktree in here is a second copy of every class
    ->withoutScanning(['.claude/worktrees'])
    ->add([
        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Arkitect\Parser\\'))
            ->should(new Constraint\NotDependOnTheseNamespaces(['Arkitect\Resolve\\', 'Arkitect\Evaluate\\']))
            ->because('parsing is the first stage and cannot know what comes after it'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Arkitect\Resolve\\'))
            ->should(new Constraint\NotDependOnTheseNamespaces(['Arkitect\Evaluate\\']))
            ->because('resolving answers questions about types, not about rules'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Arkitect\OnDemand\\'))
            ->should(new Constraint\NotDependOnTheseNamespaces([
                'Arkitect\Evaluate\\',
                'Arkitect\Command\\',
                'Arkitect\Report\\',
                'Arkitect\Cli\\',
            ]))
            ->because('reading dependencies on demand answers questions about types, like resolving'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Arkitect\Evaluate\\'))
            ->should(new Constraint\NotDependOnTheseNamespaces(['Arkitect\FileSystem\\']))
            ->because('reading files is the parser\'s job, and it is already done by now'),

        Rule::allClasses()
            ->that(new Selector\ResideInOneOfTheseNamespaces([
                'Arkitect\Evaluate\\',
                'Arkitect\Command\\',
                'Arkitect\Parser\\',
                'Arkitect\Resolve\\',
                'Arkitect\Report\\',
            ]))
            ->should(new Constraint\NotDependOnTheseNamespaces(['Arkitect\Cli\\']))
            ->because('the terminal drives the application, and nothing drives the terminal'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Arkitect\Evaluate\Selector\\'))
            ->should(new Constraint\NotDependOnTheseClasses(['Arkitect\Evaluate\Violation*']))
            ->because('a selector decides what a rule is about and never reports anything'),

        Rule::allClasses()
            ->that(new Selector\NotResideInNamespace('Arkitect\Parser\\'))
            ->should(new Constraint\NotDependOnTheseNamespaces(['PhpParser\\']))
            ->because('only the parser adapter knows which library reads PHP source'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Arkitect\Evaluate\\'))
            ->should(new Constraint\NotDependOnTheseNamespaces(['Arkitect\Report\\']))
            ->because('the rules do not know who will print their results'),
    ]);
