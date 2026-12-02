<?php

declare(strict_types=1);

use TwigCsFixer\Config\Config;
use TwigCsFixer\File\Finder;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Standard\Twig;

$finder = Finder::create()
    ->in(__DIR__ . '/templates')
    ->in(__DIR__ . '/tools/smoke-test/external-theme/templates')
;

$ruleset = new Ruleset();
$ruleset->addStandard(new Twig());

$config = new Config('zhortein/datatable-bundle');
$config->setRuleset($ruleset);
$config->setFinder($finder);

return $config;
