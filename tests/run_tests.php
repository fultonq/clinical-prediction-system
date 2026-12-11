#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap/autoload.php';

foreach (glob(__DIR__ . '/Unit/*.php') ?: [] as $testFile) {
    require_once $testFile;
}

$suites = [
    \Tests\Unit\ContainerTest::class,
    \Tests\Unit\ApplicationBoundaryTest::class,
    \Tests\Unit\AlertAndAdminTest::class,
    \Tests\Unit\PredictionRequestDtoTest::class,
    \Tests\Unit\PythonCliInferenceEngineTest::class,
    \Tests\Unit\ClinicalPredictionServiceTest::class,
    \Tests\Unit\CmsHrrpImporterTest::class,
    \Tests\Unit\CdcPlacesImporterTest::class,
    \Tests\Unit\ExternalDataPolicyTest::class,
];

$passed = 0;
$failed = 0;

foreach ($suites as $suiteClass) {
    $instance = new $suiteClass();
    foreach (get_class_methods($instance) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            $instance->{$method}();
            $passed++;
            fwrite(STDOUT, "[PASS] {$suiteClass}::{$method}\n");
        } catch (\Throwable $e) {
            $failed++;
            fwrite(STDERR, "[FAIL] {$suiteClass}::{$method} -> {$e->getMessage()}\n");
        }
    }
}

fwrite(STDOUT, "\nPHP Test Summary: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
