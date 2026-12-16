<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__)
    ->exclude(['vendor', 'var'])
    ->ignoreDotFiles(false)
    // The bin scripts have no .php extension, so the finder would miss them.
    ->append(glob(__DIR__ . '/bin/*') ?: []);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        'declare_strict_types' => true,
    ])
    ->setFinder($finder);
