<?php
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uriPath = ($uriPath === '/' || $uriPath === '') ? '/index.php' : $uriPath;

$rootDir = realpath(__DIR__ . '/..');
$targetFile = realpath($rootDir . $uriPath);

if ($targetFile && str_starts_with($targetFile, $rootDir) && is_file($targetFile) && pathinfo($targetFile, PATHINFO_EXTENSION) === 'php') {
    chdir(dirname($targetFile));
    require $targetFile;
    exit;
}

http_response_code(404);
echo '404 — Halaman tidak ditemukan.';