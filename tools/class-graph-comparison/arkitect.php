<?php

declare(strict_types=1);

use Arkitect\Config;
use Arkitect\Evaluate\Constraint;
use Arkitect\Evaluate\Rule;
use Arkitect\Evaluate\Selector;

require_once __DIR__.'/NotDependOnSubtypesOf.php';

/** @var Config $config */
$config = require __DIR__.'/../../phparkitect.php';

return $config->add([
    Rule::allClasses()
        ->that(new Selector\HaveNameMatching('*Test'))
        ->should(new Constraint\Extend('PHPUnit\Framework\Assert'))
        ->because('Extend through vendor parents'),

    Rule::allClasses()
        ->that(new Selector\ResideInNamespace('Arkitect\Command\\'))
        ->should(new Constraint\IsA('Throwable'))
        ->because('IsA on an interface internal to PHP'),

    Rule::allClasses()
        ->that(new Selector\IsA('PHPUnit\Framework\Test'))
        ->should(new Constraint\HaveTrait('PHPUnit\Framework\MockObject\Method'))
        ->because('HaveTrait on a vendor trait'),

    Rule::allClasses()
        ->that(new Selector\ResideInNamespace('Arkitect\Evaluate\Constraint\\'))
        ->should(new Constraint\Implement('Arkitect\Evaluate\Constraint\Constraint'))
        ->because('Implement inside the project'),

    Rule::allClasses()
        ->should(new NotDependOnSubtypesOf('PhpParser\NodeVisitor'))
        ->because('custom constraint on every dependency'),
]);
