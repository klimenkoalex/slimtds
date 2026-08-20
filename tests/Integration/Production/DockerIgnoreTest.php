<?php

declare(strict_types=1);

test('Docker build context excludes runtime environment configuration', function (): void {
    $repoRoot = dirname(__DIR__, 3);
    $dockerignore = file_get_contents($repoRoot . '/.dockerignore');

    expect($dockerignore)->not->toBeFalse();
    expect($dockerignore)->toMatch('/^\\.env$/m');
});
