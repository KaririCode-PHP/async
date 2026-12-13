<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-009). Versions are exact, so
// every run uses the toolchain the gates were last verified with (§32).
// psr/simple-cache and psr/event-dispatcher are not tools: the tests and the
// analysers need them for Integration\CacheIntegration and
// Integration\EventDispatchBridge, which users enable by installing the
// interface package (suggest).
return [
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
        'giorgiosironi/eris' => '1.2.1',
        'psr/simple-cache' => '3.0.0',
        'psr/event-dispatcher' => '1.0.0',
    ],
];
