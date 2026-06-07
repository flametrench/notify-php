<?php

// Copyright 2026 NDC Digital, LLC
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use Flametrench\Notify\Exceptions\NotFoundException;
use Flametrench\Notify\Exceptions\PreconditionException;
use Flametrench\Notify\InMemoryNotifyStore;
use Flametrench\Notify\Subject;

// ── Fixture loading ───────────────────────────────────────────────────────────

function notifyLoadFixture(string $name): array
{
    $path = __DIR__ . "/conformance/fixtures/notifications/{$name}.json";
    return json_decode(file_get_contents($path), associative: true);
}

// ── Test users (stable wire-format ids) ──────────────────────────────────────

function notifyTestUsers(): array
{
    return [
        'recipient' => 'usr_0190f2a81b3c7abc8123000000000001',
        'intruder'  => 'usr_0190f2a81b3c7abc8123000000000099',
    ];
}

// ── Variable resolution ───────────────────────────────────────────────────────

function notifyResolve(mixed $value, array $vars): mixed
{
    if (is_string($value)) {
        return preg_replace_callback('/\{([^}]+)\}/', fn($m) => $vars[$m[1]] ?? $m[0], $value);
    }
    if (is_array($value)) {
        return array_map(fn($v) => notifyResolve($v, $vars), $value);
    }
    return $value;
}

// ── Superset assertion ────────────────────────────────────────────────────────

function notifyAssertSuperset(array $expected, array $actual, string $path = ''): void
{
    foreach ($expected as $key => $expectedVal) {
        $fullPath = $path ? "{$path}.{$key}" : $key;
        expect(array_key_exists($key, $actual))->toBeTrue("Missing key: {$fullPath}");
        $actualVal = $actual[$key];
        if (is_array($expectedVal) && is_array($actualVal)) {
            notifyAssertSuperset($expectedVal, $actualVal, $fullPath);
        } else {
            expect($actualVal)->toBe($expectedVal, "Mismatch at {$fullPath}");
        }
    }
}

// ── Op dispatch ───────────────────────────────────────────────────────────────

function notifyInvokeOp(
    string $op,
    array $input,
    InMemoryNotifyStore $store,
    array $vars,
    array $users,
    array $testUsers,
): mixed {
    $in = notifyResolve($input, $vars);

    // Default recipient_usr_id: first user in the test's users list
    $defaultUsrId = $testUsers[$users[0]] ?? null;

    return match ($op) {
        'create_notification' => $store->createNotification(
            recipientUsrId: $in['recipient_usr_id'],
            scope: $in['scope'],
            type: $in['type'],
            subject: new Subject($in['subject']['kind'], $in['subject']['id']),
            data: $in['data'] ?? [],
        ),
        'get_notification' => $store->getNotification(
            id: $in['id'],
            recipientUsrId: $in['recipient_usr_id'] ?? $defaultUsrId,
        ),
        'mark_read' => $store->markRead(
            id: $in['id'],
            recipientUsrId: $in['recipient_usr_id'] ?? $defaultUsrId,
        ),
        'mark_unread' => $store->markUnread(
            id: $in['id'],
            recipientUsrId: $in['recipient_usr_id'] ?? $defaultUsrId,
        ),
        'dismiss' => $store->dismiss(
            id: $in['id'],
            recipientUsrId: $in['recipient_usr_id'] ?? $defaultUsrId,
        ),
        default => throw new \RuntimeException("Unknown op: {$op}"),
    };
}

// ── Error class mapping ───────────────────────────────────────────────────────

function notifyExpectedErrorClass(string $name): string
{
    return match ($name) {
        'NotFoundError'      => NotFoundException::class,
        'PreconditionError'  => PreconditionException::class,
        default              => throw new \RuntimeException("Unknown error name: {$name}"),
    };
}

// ── Test runner ───────────────────────────────────────────────────────────────

function notifyRunTest(array $test, array $testUsers): void
{
    $store   = new InMemoryNotifyStore();
    $vars    = $testUsers; // seed with user aliases
    $users   = $test['users'] ?? array_keys($testUsers);

    foreach ($test['steps'] as $step) {
        $op       = $step['op'];
        $input    = $step['input'] ?? [];
        $expected = $step['expected'] ?? null;
        $captures = $step['captures'] ?? [];

        if ($expected !== null && isset($expected['error'])) {
            $errorClass = notifyExpectedErrorClass($expected['error']);
            $threw = false;
            try {
                notifyInvokeOp($op, $input, $store, $vars, $users, $testUsers);
            } catch (\Throwable $e) {
                $threw = true;
                expect($e)->toBeInstanceOf($errorClass,
                    "Expected {$expected['error']} but got " . get_class($e));
            }
            expect($threw)->toBeTrue("Expected {$expected['error']} to be thrown for op '{$op}'");
        } else {
            $result = notifyInvokeOp($op, $input, $store, $vars, $users, $testUsers);

            // Capture fields from result
            foreach ($captures as $varName => $path) {
                $arr = method_exists($result, 'toArray') ? $result->toArray() : (array) $result;
                $parts = explode('.', $path);
                $val = $arr;
                foreach ($parts as $part) {
                    $val = $val[$part] ?? null;
                }
                $vars[$varName] = $val;
            }

            // Assert superset if expected.result is specified
            if ($expected !== null && isset($expected['result'])) {
                $arr = method_exists($result, 'toArray') ? $result->toArray() : (array) $result;
                $expectedResolved = notifyResolve($expected['result'], $vars);
                notifyAssertSuperset($expectedResolved, $arr);
            }
        }
    }
}

// ── Describe blocks ───────────────────────────────────────────────────────────

$testUsers = notifyTestUsers();

foreach (['recipient-scope', 'lifecycle-shape'] as $fixtureName) {
    $fixture = notifyLoadFixture($fixtureName);
    $cap     = $fixture['capability'];
    $op      = $fixture['operation'];
    $level   = $fixture['conformance_level'];

    describe("Conformance · {$cap}.{$op} [{$level}]", function () use ($fixture, $testUsers) {
        foreach ($fixture['tests'] as $test) {
            $testId   = $test['id'];
            $testDesc = $test['description'] ?? $testId;
            it("[{$testId}] {$testDesc}", function () use ($test, $testUsers) {
                notifyRunTest($test, $testUsers);
            });
        }
    });
}
