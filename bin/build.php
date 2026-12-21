<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$build = $root . '/build';
$stage = $build . '/stage/alef-id-login';
$archive = $build . '/alef-id-login-0.1.0.zip';
if (!is_dir($build) && !mkdir($build, 0775, true) && !is_dir($build)) {
    throw new RuntimeException('Unable to create the build directory.');
}
removeDirectory(dirname($stage));
if (!mkdir($stage, 0775, true) && !is_dir($stage)) {
    throw new RuntimeException('Unable to create the release staging directory.');
}

try {
    foreach (['src', 'assets', 'languages'] as $directory) {
        copyDirectory($root . '/' . $directory, $stage . '/' . $directory);
    }
    $local = is_file($root . '/composer.local.json');
    $manifestName = $local ? 'composer.local.json' : 'composer.json';
    $lockName = $local ? 'composer.local.lock' : 'composer.lock';
    $manifest = json_decode(file_get_contents($root . '/' . $manifestName), true, 512, JSON_THROW_ON_ERROR);
    if ($local) {
        $sdkPath = realpath($root . '/../../packages/php/alef-id-php');
        if ($sdkPath === false) {
            throw new RuntimeException('The local ALEF ID SDK path is unavailable.');
        }
        $manifest['repositories'][0]['url'] = $sdkPath;
    }
    file_put_contents($stage . '/' . $manifestName, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    if (is_readable($root . '/' . $lockName)) {
        $lock = json_decode(file_get_contents($root . '/' . $lockName), true, 512, JSON_THROW_ON_ERROR);
        if ($local) {
            foreach ($lock['packages'] as &$package) {
                if ($package['name'] === 'alef/alef-id-php') {
                    $package['dist']['url'] = $sdkPath;
                }
            }
            unset($package);
        }
        file_put_contents($stage . '/' . $lockName, json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    $composer = getenv('COMPOSER_BINARY') ?: 'composer';
    $command = is_file($composer) ? [PHP_BINARY, $composer] : [$composer];
    $command = array_merge($command, [
        'install',
        '--no-dev',
        '--classmap-authoritative',
        '--no-interaction',
        '--prefer-dist',
    ]);
    $environment = array_merge(getenv(), [
        'COMPOSER' => $manifestName,
        'COMPOSER_VENDOR_DIR' => $stage . '/vendor',
    ]);
    if ($local && is_readable($stage . '/' . $lockName)) {
        $refresh = is_file($composer) ? [PHP_BINARY, $composer] : [$composer];
        runProcess(array_merge($refresh, ['update', '--lock', '--no-install', '--no-interaction', '--no-audit']), $stage, $environment);
    }
    runProcess($command, $stage, $environment);
    if ($local) {
        foreach (['vendor', 'tests', 'build', 'examples', '.phpunit.cache'] as $developmentPath) {
            removeDirectory($stage . '/vendor/alef/alef-id-php/' . $developmentPath);
        }
    }
    if (!is_readable($stage . '/vendor/autoload.php') || is_dir($stage . '/vendor/phpunit')) {
        throw new RuntimeException('Production Composer dependencies were not installed correctly.');
    }

    $zip = new ZipArchive();
    if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Unable to create the release ZIP.');
    }
    foreach (['alef-id-login.php', 'uninstall.php', 'README.md', 'readme.txt', 'CHANGELOG.md', 'LICENSE', 'composer.json'] as $file) {
        if (!is_readable($root . '/' . $file)) {
            throw new RuntimeException('Required release file is missing: ' . $file);
        }
        $zip->addFile($root . '/' . $file, 'alef-id-login/' . $file);
    }
    if (is_readable($root . '/composer.lock')) {
        $zip->addFile($root . '/composer.lock', 'alef-id-login/composer.lock');
    }
    foreach (['src', 'assets', 'languages', 'docs'] as $directory) {
        addDirectory($zip, $root . '/' . $directory, 'alef-id-login/' . $directory);
    }
    addDirectory($zip, $stage . '/vendor', 'alef-id-login/vendor');
    $zip->close();

    echo 'Built ' . $archive . PHP_EOL;
    echo 'SHA-256 ' . hash_file('sha256', $archive) . PHP_EOL;
} finally {
    removeDirectory(dirname($stage));
}

function addDirectory(ZipArchive $zip, string $source, string $prefix): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY,
    );
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $relative = substr($file->getPathname(), strlen($source) + 1);
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
        $zip->addFile($file->getPathname(), $prefix . '/' . $relative);
    }
}

function copyDirectory(string $source, string $destination): void
{
    if (!mkdir($destination, 0775, true) && !is_dir($destination)) {
        throw new RuntimeException('Unable to create a staging directory.');
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($iterator as $item) {
        $target = $destination . '/' . substr($item->getPathname(), strlen($source) + 1);
        if ($item->isDir()) {
            if (!is_dir($target) && !mkdir($target, 0775, true)) {
                throw new RuntimeException('Unable to create a staged subdirectory.');
            }
        } elseif (!copy($item->getPathname(), $target)) {
            throw new RuntimeException('Unable to copy a staged source file.');
        }
    }
}

function runProcess(array $command, string $cwd, ?array $environment = null): string
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $environment);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the release process.');
    }
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    $status = proc_close($process);
    echo $output;
    if ($status !== 0) {
        throw new RuntimeException('The release process failed with status ' . $status . '.');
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
