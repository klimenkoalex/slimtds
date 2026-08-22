<?php

declare(strict_types=1);

/*
 * `php_server` expands to its own try_files + file_server pair, so any file
 * that exists under the web root is answered straight off disk and never
 * reaches PHP. public/p.js is a Bun build artefact living exactly there, so a
 * production Caddyfile can name the path perfectly and still ship the bare
 * bundle without the sample-rate prefix ScriptController exists to add.
 *
 * Reading the Caddyfile as text cannot see that. This boots the real
 * production config on a spare port and asks it for /p.js.
 */

/** Grabs a port the kernel just confirmed is free. */
function reserveFreePort(): int
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($sock === false) {
        throw new RuntimeException('cannot reserve a port: ' . $errstr);
    }
    $name = (string)stream_socket_get_name($sock, false);
    fclose($sock);

    return (int)substr($name, (int)strrpos($name, ':') + 1);
}

/**
 * Boots frankenphp on $configPath and returns its answer to GET /p.js.
 *
 * @param  array<string,string> $extraEnv
 * @return array{status:int,body:string}
 */
function fetchPixelThroughCaddyfile(string $configPath, int $port, array $extraEnv): array
{
    $log  = (string)tempnam(sys_get_temp_dir(), 'pixel-routing-');
    $proc = proc_open(
        ['frankenphp', 'run', '--config', $configPath],
        [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
        $pipes,
        null,
        array_merge(getenv(), $extraEnv),
    );

    if (!is_resource($proc)) {
        throw new RuntimeException('cannot start frankenphp on ' . $configPath);
    }

    try {
        $url      = 'http://127.0.0.1:' . $port . '/p.js';
        $context  = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
        $deadline = microtime(true) + 30.0;

        while (microtime(true) < $deadline) {
            usleep(200_000);
            $body = @file_get_contents($url, false, $context);
            if ($body === false) {
                continue; // still booting its workers
            }

            $status = 0;
            foreach ($http_response_header as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) {
                    $status = (int)$m[1];
                }
            }

            return ['status' => $status, 'body' => $body];
        }

        throw new RuntimeException(
            'frankenphp never answered on port ' . $port . '; its log said:' . PHP_EOL
            . (string)file_get_contents($log),
        );
    } finally {
        proc_terminate($proc);
        proc_close($proc);
        @unlink($log);
    }
}

test('production /p.js is rendered by the pixel controller, not served off disk', function (string $relativePath): void {
    if (trim((string)shell_exec('command -v frankenphp 2>/dev/null')) === '') {
        $this->markTestSkipped('frankenphp is not on PATH — run this inside the app container');
    }

    $repoRoot = dirname(__DIR__, 3);
    $bundle   = $repoRoot . '/public/p.js';
    if (!is_file($bundle)) {
        $this->markTestSkipped('public/p.js is not built in this checkout — run `make build-assets`');
    }

    // A rate no other fixture uses, so a bundle served off disk (no prefix at
    // all) and a hard-coded default (100) both fail loudly.
    $previous = pdo()->query("SELECT value FROM core.settings WHERE key = 'rrweb_sample_rate'")
        ->fetchColumn();
    pdo()->exec(
        "INSERT INTO core.settings (key, value) VALUES ('rrweb_sample_rate', '43')
         ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value",
    );

    try {
        $port   = reserveFreePort();
        $answer = fetchPixelThroughCaddyfile($repoRoot . '/' . $relativePath, $port, [
            'CF_LISTEN_PORT' => (string)$port,        // Caddyfile.cf listens here
            'DOMAIN'         => 'http://127.0.0.1:' . $port, // Caddyfile.direct; http:// keeps auto-TLS off
        ]);
    } finally {
        if ($previous === false) {
            pdo()->exec("DELETE FROM core.settings WHERE key = 'rrweb_sample_rate'");
        } else {
            pdo()->exec(
                "UPDATE core.settings SET value = '" . (string)$previous . "' WHERE key = 'rrweb_sample_rate'",
            );
        }
    }

    $prefix = 'window.__slim={"rate":43};' . "\n";

    expect($answer['status'])->toBe(200);
    // Compared as a slice, not with toStartWith: a bundle served off disk is
    // 200+ KB and would be dumped whole into the failure message.
    expect(substr($answer['body'], 0, strlen($prefix)))->toBe($prefix);
    // Prefix plus the whole bundle — nothing truncated, nothing substituted.
    expect(strlen($answer['body']))->toBe(strlen($prefix) + (int)filesize($bundle));
})->with([
    'Cloudflare production mode' => 'config/frankenphp/Caddyfile.cf',
    'direct production mode' => 'config/frankenphp/Caddyfile.direct',
]);
