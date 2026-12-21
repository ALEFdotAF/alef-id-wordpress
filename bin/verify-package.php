<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$archive = $root . '/build/alef-id-login-0.1.0.zip';
$extract = $root . '/build/verify';
if (!is_readable($archive)) {
    throw new RuntimeException('Build the release ZIP before running package verification.');
}
removeDirectory($extract);
if (!mkdir($extract, 0775, true) && !is_dir($extract)) {
    throw new RuntimeException('Unable to create the package verification directory.');
}

try {
    $zip = new ZipArchive();
    if ($zip->open($archive) !== true) {
        throw new RuntimeException('The release ZIP cannot be opened.');
    }
    $required = [
        'alef-id-login/alef-id-login.php',
        'alef-id-login/README.md',
        'alef-id-login/CHANGELOG.md',
        'alef-id-login/LICENSE',
        'alef-id-login/assets/block.json',
        'alef-id-login/vendor/autoload.php',
        'alef-id-login/vendor/alef/alef-id-php/src/AlefIdClient.php',
    ];
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $name = $zip->getNameIndex($index);
        if (!is_string($name) || str_contains($name, '..') || str_starts_with($name, '/')) {
            throw new RuntimeException('Unsafe ZIP member detected.');
        }
        if (!str_starts_with($name, 'alef-id-login/')
            || preg_match('#^alef-id-login/(tests?|build|bin|node_modules)(/|$)#', $name) === 1
            || preg_match('#(^|/)(tests?|\.phpunit\.cache)(/|$)#', $name) === 1
            || str_contains($name, '/vendor/alef/alef-id-php/vendor/')
            || str_contains($name, '/vendor/phpunit/')
            || str_contains($name, 'composer.local')) {
            throw new RuntimeException('Development or unexpected member in release ZIP: ' . $name);
        }
    }
    foreach ($required as $name) {
        if ($zip->locateName($name) === false) {
            throw new RuntimeException('Release ZIP is missing ' . $name);
        }
    }
    if (!$zip->extractTo($extract)) {
        throw new RuntimeException('Unable to extract the release ZIP.');
    }
    $zip->close();

    $plugin = $extract . '/alef-id-login';
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($plugin, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY,
    );
    $phpFiles = 0;
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $phpFiles++;
        runProcess([PHP_BINARY, '-l', $file->getPathname()]);
    }
    $smoke = runProcess([PHP_BINARY, $root . '/tests/Fixtures/package-smoke.php', $plugin]);
    echo $smoke;
    echo 'PASS: clean ZIP extraction, ' . $phpFiles . ' PHP files linted, production autoload, activation, and plugin boot.' . PHP_EOL;
} finally {
    removeDirectory($extract);
}

function runProcess(array $command): string
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start package verification.');
    }
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException('Package verification command failed: ' . $output);
    }
    return $output;
}

function removeDirectory(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}
