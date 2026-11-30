<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/storage.php';

$name = (string)($_GET['f'] ?? '');
if (!isValidUploadedImageName($name)) {
    http_response_code(404);
    exit;
}

$file = getUploadedCoversDir() . '/' . $name;
if (!is_file($file) || !is_readable($file)) {
    http_response_code(404);
    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(415);
    exit;
}

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=300');
header('Content-Length: ' . (string)filesize($file));
readfile($file);
