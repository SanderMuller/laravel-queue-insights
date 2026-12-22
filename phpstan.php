<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::package()
    ->withPaths([
        'src',
        'tests',
    ])
    ->withParameters([
        // Analyse against the whole supported PHP range (composer.json: php ^8.4).
        'phpVersion' => [
            'min' => 80400,
            'max' => 80600,
        ],
        'type_perfect' => [
            'narrow_param' => false,
            'no_param_type_removal' => true,
            'no_isset_on_object' => true,
            'no_empty_on_object' => true,
        ],
    ])
    // Larastan ≥ 3.15 resolves `Redis::connection()` to the client the
    // dev install's config names (phpredis). The package also supports
    // predis, so Redis-connection accessors must keep the abstract
    // `Connection` return type.
    ->withIgnoredError(identifier: 'typePerfect.narrowReturnObjectType', message: '#PhpRedisConnection#', reportUnmatched: false)
    // Livewire's Testable became generic (`Testable<TComponent>`) in v4 but
    // was non-generic in v3. Our composer constraint is `^3.0 || ^4.0` so
    // PHPStan sees a different shape depending on which Livewire is locked
    // in the dev install:
    // - PHPStan-on-v4 wants `@return Testable<TComponent>`
    // - PHPStan-on-v3 rejects the generic as "Testable is not generic"
    // No single PHPDoc satisfies both. The helper below is local to one
    // test file; we ignore both error identifiers for that path so the
    // matrix stays green across the dual-Livewire support window.
    ->withIgnoredError(identifier: 'missingType.generics', paths: ['tests/Feature/Http/DetailsModalTest.php'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'generics.notGeneric', paths: ['tests/Feature/Http/DetailsModalTest.php'], reportUnmatched: false)
    // Test-only dynamic method calls PHPStan can't statically resolve:
    // Mockery fluent-mock chains (->once() / ->andReturn()), Pest's
    // TestCall higher-order API, and Livewire component + test-response
    // methods. (Pest closure `$this` itself is resolved by peststan.)
    ->withIgnoredError(identifier: 'method.notFound', paths: ['tests/'], reportUnmatched: false)
    // Package `@internal` classes legitimately have unit tests. Scope
    // these suppressions to the specific test files so the rest of the
    // test tree still enforces the @internal boundary.
    ->withIgnoredError(identifier: 'staticMethod.internalClass', paths: ['tests/Feature/Cluster/', 'tests/Unit/Alerts/', 'tests/Unit/Dashboard/', 'tests/Unit/QueueAggregatesTest.php', 'tests/Unit/Prometheus/', 'tests/Unit/Scheduler/', 'tests/Unit/Support/SentryExceptionEventRegistryTest.php', 'tests/Feature/Scheduler/SentryHookInstallTest.php', 'tests/Pest.php'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'return.internalClass', paths: ['tests/Unit/Alerts/', 'tests/Unit/Dashboard/', 'tests/Unit/QueueAggregatesTest.php', 'tests/Feature/AlertingNotificationsTest.php', 'tests/Feature/AlertingSchedulerTest.php', 'tests/Unit/Prometheus/', 'tests/Feature/Prometheus/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'new.internalClass', paths: ['tests/Feature/Cluster/', 'tests/Feature/Support/RedisBatchTest.php', 'tests/Unit/Alerts/', 'tests/Unit/Dashboard/', 'tests/Unit/QueueAggregatesTest.php', 'tests/Feature/AlertingNotificationsTest.php', 'tests/Feature/AlertingSchedulerTest.php', 'tests/Unit/Prometheus/', 'tests/Feature/Prometheus/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'property.internalClass', paths: ['tests/Feature/AlertingNotificationsTest.php', 'tests/Feature/AlertingDetectorsTest.php', 'tests/Feature/AlertingClassDetectorsTest.php', 'tests/Feature/AlertingBacklogGrowingTest.php', 'tests/Feature/AlertingSchedulerTest.php', 'tests/Feature/AlertingTest.php', 'tests/Feature/Alerts/', 'tests/Feature/Http/AlertsDashboardTest.php', 'tests/Unit/Alerts/', 'tests/Unit/Dashboard/', 'tests/Unit/Prometheus/', 'tests/Feature/Prometheus/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'classConstant.internalEnum', paths: ['tests/Unit/Dashboard/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'parameter.internalClass', paths: ['tests/Feature/AlertingClassDetectorsTest.php', 'tests/Feature/AlertingDetectorsTest.php', 'tests/Feature/AlertingNotificationsTest.php', 'tests/Feature/Prometheus/'], reportUnmatched: false)
    // PHPUnit's AssertionFailedError / ExpectationFailedException are marked @internal
    // but legitimately referenced from tests when asserting on assertion failures
    ->withIgnoredError(identifier: 'classConstant.internalClass', paths: ['tests/'], reportUnmatched: false)
    // Pest higher-order expectations and test helpers return mixed
    ->withIgnoredError(identifier: 'method.nonObject', paths: ['tests/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'staticMethod.dynamicCall', paths: ['tests/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'offsetAccess.nonOffsetAccessible', paths: ['tests/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'property.nonObject', paths: ['tests/'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'property.notFound', paths: ['tests/'], reportUnmatched: false)
    // tests/Feature/QueueInsightsWorkSignalTest.php must use
    // `proc_open` + `posix_kill` to launch the supervisor as its
    // own subprocess and forward SIGTERM. The spec
    // (internal/specs/queue-insights-work-command.md §4.2) mandates
    // this pattern because in-process pcntl handling is unsafe
    // under PHPUnit's process model. The disallowed-calls extension
    // is otherwise the right default — scope the exception narrowly
    // to this one file.
    ->withIgnoredError(identifier: 'disallowed.function', paths: ['tests/Feature/QueueInsightsWorkSignalTest.php'], reportUnmatched: false)
    // SupervisorLauncher seeds APP_KEY via putenv before the Laravel
    // app boots — without it, CI fresh installs (no `.env` in the
    // testbench skeleton) abort before the supervisor's "Booting …"
    // line. Same narrow-scope exception as the signal test above.
    ->withIgnoredError(identifier: 'disallowed.function', paths: ['tests/Fixtures/SupervisorLauncher.php'], reportUnmatched: false)
    // SnapshotterRaceRunner seeds APP_KEY via putenv for the same
    // reason as SupervisorLauncher — testbench's bundled skeleton
    // has no `.env` on fresh CI installs.
    ->withIgnoredError(identifier: 'disallowed.function', paths: ['tests/Fixtures/SnapshotterRaceRunner.php'], reportUnmatched: false)
    // Same APP_KEY-on-fresh-CI reason as the two launchers above.
    ->withIgnoredError(identifier: 'disallowed.function', paths: ['tests/Fixtures/DashboardBootProbe.php'], reportUnmatched: false)
    // Upstream Testbench PHPDoc bug: `Application::configure()` reads the
    // option key `enables_package_discoveries` at runtime
    // (testbench-core Foundation/Application.php — `isset($options['enables_package_discoveries'])`),
    // but its `create()` PHPDoc types the option as `enabled_package_discoveries`.
    // Our fixtures pass the runtime-correct `enables_…` key (renaming to the
    // typed `enabled_…` would make Testbench silently ignore it, so package
    // discovery would not be disabled and the fixture boot would fail on the
    // missing `livewire.finder` binding). No value satisfies both the type
    // and the runtime, so we scope-ignore the type error on these two files
    // until the upstream PHPDoc is corrected. Mirrors the Livewire-generics
    // cross-version exception above.
    ->withIgnoredError(message: '#Application::create\\(\\) expects .* array\\{enables_package_discoveries: false\\} given\\.#', paths: ['tests/Fixtures/SnapshotterRaceRunner.php', 'tests/Fixtures/SupervisorLauncher.php', 'tests/Fixtures/DashboardBootProbe.php'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'staticMethod.void', paths: ['tests/Feature/QueueInsightsWorkSignalTest.php'], reportUnmatched: false)
    ->withIgnoredError(identifier: 'pest.redundantExpectation', paths: ['tests/Feature/QueueInsightsWorkSignalTest.php'], reportUnmatched: false)
    ->build();
