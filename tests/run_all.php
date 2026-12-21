<?php

declare(strict_types=1);

use Tests\Support\TestRunner;

// Load the testing infrastructure.
require_once __DIR__ . '/Support/BgaTestHarness.php';
require_once __DIR__ . '/Support/TestRunner.php';

// Load all available test suites.
require_once __DIR__ . '/AcceptRejectStateTest.php';
require_once __DIR__ . '/ChallengeResolutionStateTest.php';
require_once __DIR__ . '/DrawCardStateTest.php';
require_once __DIR__ . '/EndScoreAndFlowTest.php';
require_once __DIR__ . '/GameTest.php';
require_once __DIR__ . '/PassCardStateTest.php';
require_once __DIR__ . '/AdditionalGameTests.php';
// Execute all registered tests.
exit(TestRunner::run());
