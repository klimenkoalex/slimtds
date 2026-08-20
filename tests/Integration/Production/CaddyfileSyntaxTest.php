<?php

declare(strict_types=1);

test('production Caddyfiles keep static handlers in valid block form', function (string $relativePath): void {
    $repoRoot = dirname(__DIR__, 3);
    $caddyfile = file_get_contents($repoRoot . '/' . $relativePath);

    expect($caddyfile)->not->toBeFalse();
    expect($caddyfile)->toContain("handle @static {\n        file_server\n    }");
    expect($caddyfile)->not->toMatch('/handle @static \\{ file_server \\}/');
})->with([
    'Cloudflare production mode' => 'config/frankenphp/Caddyfile.cf',
    'direct production mode' => 'config/frankenphp/Caddyfile.direct',
]);
