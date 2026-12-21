<?php

declare(strict_types=1);

namespace Tests\Support;

final class TestRunner
{
    /** @var array<string, array<int, array{name: string, callback: callable}>> */
    private static array $suites = [];

    public static function suite(string $suiteName, callable $register): void
    {
        $register(new SuiteBuilder($suiteName));
    }

    public static function addTest(string $suiteName, string $name, callable $callback): void
    {
        self::$suites[$suiteName][] = [
            'name' => $name,
            'callback' => $callback,
        ];
    }

    public static function run(): int
    {
        $totalPassed = 0;
        $totalFailed = 0;

        foreach (self::$suites as $suiteName => $tests) {
            echo "=== $suiteName ===" . PHP_EOL;
            foreach ($tests as $test) {
                try {
                    ($test['callback'])();
                    echo "  [PASS] {$test['name']}" . PHP_EOL;
                    $totalPassed++;
                } catch (\Throwable $e) {
                    echo "  [FAIL] {$test['name']}: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})" . PHP_EOL;
                    $totalFailed++;
                }
            }
            echo PHP_EOL;
        }

        echo "Results: $totalPassed passed, $totalFailed failed" . PHP_EOL;
        self::$suites = [];

        return $totalFailed > 0 ? 1 : 0;
    }

    public static function runIfEntryPoint(string $file): void
    {
        $entry = $_SERVER['SCRIPT_FILENAME'] ?? '';
        if ($entry !== '' && realpath($entry) === realpath($file)) {
            exit(self::run());
        }
    }

    public static function expectSame(mixed $expected, mixed $actual, string $context = ''): void
    {
        if ($expected !== $actual) {
            $prefix = $context !== '' ? "$context: " : '';
            throw new \RuntimeException(
                $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    public static function expectTrue(bool $value, string $message = 'Expected true, got false'): void
    {
        if ($value !== true) {
            throw new \RuntimeException($message);
        }
    }

    public static function expectFalse(bool $value, string $message = 'Expected false, got true'): void
    {
        if ($value !== false) {
            throw new \RuntimeException($message);
        }
    }

    public static function expectNull(mixed $value, string $message = 'Expected null'): void
    {
        if ($value !== null) {
            throw new \RuntimeException($message . ', got ' . var_export($value, true));
        }
    }

    public static function expectNotNull(mixed $value, string $message = 'Expected non-null value'): void
    {
        if ($value === null) {
            throw new \RuntimeException($message);
        }
    }

    public static function expectCount(int $expectedCount, array $items, string $context = ''): void
    {
        $actualCount = count($items);
        if ($expectedCount !== $actualCount) {
            $prefix = $context !== '' ? "$context: " : '';
            throw new \RuntimeException($prefix . "Expected count $expectedCount, got $actualCount");
        }
    }

    public static function expectContains(string $needle, string $haystack, string $context = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            $prefix = $context !== '' ? "$context: " : '';
            throw new \RuntimeException($prefix . "Expected string to contain '$needle', got '$haystack'");
        }
    }

    public static function expectArrayHasKey(string|int $key, array $array, string $context = ''): void
    {
        if (!array_key_exists($key, $array)) {
            $prefix = $context !== '' ? "$context: " : '';
            throw new \RuntimeException($prefix . "Expected array to have key '$key'");
        }
    }

    public static function expectArrayNotHasKey(string|int $key, array $array, string $context = ''): void
    {
        if (array_key_exists($key, $array)) {
            $prefix = $context !== '' ? "$context: " : '';
            throw new \RuntimeException($prefix . "Expected array NOT to have key '$key'");
        }
    }

    public static function expectException(
        string $exceptionClass,
        callable $callback,
        ?string $expectedMessageSubstring = null
    ): void {
        try {
            $callback();
        } catch (\Throwable $e) {
            if (!($e instanceof $exceptionClass)) {
                throw new \RuntimeException(
                    "Expected $exceptionClass, got " . get_class($e) . " ({$e->getMessage()})"
                );
            }
            if ($expectedMessageSubstring !== null && !str_contains($e->getMessage(), $expectedMessageSubstring)) {
                throw new \RuntimeException(
                    "Expected exception message to contain '$expectedMessageSubstring', got '{$e->getMessage()}'"
                );
            }
            return;
        }

        throw new \RuntimeException("Expected $exceptionClass, but no exception was thrown");
    }
}

final class SuiteBuilder
{
    public function __construct(private string $suiteName) {}

    public function test(string $name, callable $callback): void
    {
        TestRunner::addTest($this->suiteName, $name, $callback);
    }
}