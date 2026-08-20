<?php

declare(strict_types=1);

/*
 * The production Caddyfiles are only ever read by one thing: the FrankenPHP
 * binary in the runtime image. Asserting on their text says nothing about
 * whether that binary accepts them — a file can hold the exact expected
 * substring and still fail to parse a line below it, which is how these two
 * shipped broken. So hand the real file to the real parser.
 */

test('production Caddyfiles are accepted by the runtime that serves them', function (string $relativePath): void {
    if (trim((string)shell_exec('command -v frankenphp 2>/dev/null')) === '') {
        $this->markTestSkipped('frankenphp is not on PATH — run this inside the app container');
    }

    $configPath = dirname(__DIR__, 3) . '/' . $relativePath;

    $proc = proc_open(
        ['frankenphp', 'adapt', '--config', $configPath, '--adapter', 'caddyfile'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        array_merge(getenv(), [
            // Both files interpolate a placeholder. Left empty, the site
            // address is empty too and the parse fails for the wrong reason.
            'CF_LISTEN_PORT' => '80',
            'DOMAIN'         => 'tds.example.com',
        ]),
    );

    if (!is_resource($proc)) {
        throw new RuntimeException('cannot start frankenphp');
    }

    stream_get_contents($pipes[1]);
    $stderr = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    // `adapt` reports the offending line on stderr; carry it into the failure
    // so a broken file names its own problem instead of just "expected 0".
    $complaints = array_filter(
        explode(PHP_EOL, $stderr),
        static fn (string $line): bool => str_contains($line, '"level":"error"') || str_contains($line, 'Error:'),
    );

    expect($exitCode)->toBe(0, $relativePath . ' — ' . implode(PHP_EOL, $complaints));
})->with([
    'Cloudflare production mode' => 'config/frankenphp/Caddyfile.cf',
    'direct production mode' => 'config/frankenphp/Caddyfile.direct',
]);
