<?php

declare(strict_types=1);

test('production p.js reaches the runtime sampling controller', function (string $relativePath): void {
    $repoRoot = dirname(__DIR__, 3);
    $caddyfile = file_get_contents($repoRoot . '/' . $relativePath);

    expect($caddyfile)->not->toBeFalse();
    expect($caddyfile)->not->toMatch('/@static\s+path[^\n]*\/p\.js/');
})->with([
    'Cloudflare production mode' => 'config/frankenphp/Caddyfile.cf',
    'direct production mode' => 'config/frankenphp/Caddyfile.direct',
]);
