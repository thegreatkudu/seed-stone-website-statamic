<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Ask a fresh artisan process where it thinks the public folder is.
 */
function publicPathFromArtisan(array $environment): string
{
    $result = Process::path(base_path())
        ->env($environment)
        ->run(['php', 'artisan', 'tinker', '--execute', 'echo public_path();']);

    return trim($result->output());
}

it('keeps the standard public folder when APP_PUBLIC_PATH is not set', function () {
    expect(publicPathFromArtisan(['APP_PUBLIC_PATH' => '']))->toBe(base_path('public'));
});

it('uses APP_PUBLIC_PATH as the public folder on DirectAdmin hosting', function () {
    $webRoot = storage_path('framework/testing/public_html');
    File::ensureDirectoryExists($webRoot);

    expect(publicPathFromArtisan(['APP_PUBLIC_PATH' => $webRoot]))->toBe(realpath($webRoot));

    File::deleteDirectory($webRoot);
});

it('resolves a relative APP_PUBLIC_PATH from the app folder', function () {
    $webRoot = storage_path('framework/testing/public_html');
    File::ensureDirectoryExists($webRoot);

    expect(publicPathFromArtisan(['APP_PUBLIC_PATH' => 'storage/framework/testing/public_html']))->toBe(realpath($webRoot));

    File::deleteDirectory($webRoot);
});
