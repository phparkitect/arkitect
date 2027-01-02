<?php

declare(strict_types=1);

// run from the root of a Sylius checkout with its dependencies installed

use Arkitect\Config;
use Arkitect\Evaluate\Constraint;
use Arkitect\Evaluate\Rule;
use Arkitect\Evaluate\Selector;

require_once __DIR__.'/NotDependOnSubtypesOf.php';

return Config::create((string) getcwd())
    ->withTargetPhpVersion('8.5')
    ->add([
        Rule::allClasses()
            ->that(new Selector\Implement('Sylius\Bundle\GridBundle\Grid\GridInterface'))
            ->should(new Constraint\IsFinal())
            ->because('selector on a vendor interface'),

        Rule::allClasses()
            ->that(new Selector\HaveNameMatching('*Subscriber'))
            ->should(new Constraint\Implement('Symfony\Component\EventDispatcher\EventSubscriberInterface'))
            ->because('Implement on a vendor interface'),

        Rule::allClasses()
            ->that(new Selector\HaveNameMatching('*Type'))
            ->should(new Constraint\Extend('Symfony\Component\Form\AbstractType'))
            ->because('Extend through vendor parents'),

        Rule::allClasses()
            ->that(new Selector\HaveNameMatching('*Test'))
            ->should(new Constraint\Extend('PHPUnit\Framework\TestCase'))
            ->because('Extend through the parents of test cases'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Sylius\Component\*\Model\\'))
            ->should(new Constraint\IsA('Sylius\Resource\Model\ResourceInterface'))
            ->because('IsA on a vendor interface'),

        Rule::allClasses()
            ->that(new Selector\HaveNameMatching('*Exception'))
            ->should(new Constraint\IsA('RuntimeException'))
            ->because('IsA on a class internal to PHP'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Sylius\Component\*\Model\\'))
            ->should(new Constraint\HaveTrait('Sylius\Resource\Model\TimestampableTrait'))
            ->because('HaveTrait on a vendor trait'),

        Rule::allClasses()
            ->should(new NotDependOnSubtypesOf('Symfony\Contracts\EventDispatcher\Event'))
            ->because('custom constraint on every dependency'),

        Rule::allClasses()
            ->that(new Selector\ResideInNamespace('Sylius\Component\\'))
            ->should(new Constraint\DependOnlyOnTheseNamespaces(['Sylius\Component\\', 'Sylius\Resource\\', 'Doctrine\\']))
            ->because('functions and classes a component depends on'),
    ]);
