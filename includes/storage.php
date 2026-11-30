<?php

declare(strict_types=1);

require_once __DIR__ . '/db_config.php';

/**
 * Returns the configured EFS upload root directory without a trailing slash.
 */
function getUploadRoot(): string
{
    $root = rtrim(env_str('UPLOAD_DIR', '/mnt/papertrail-uploads'), '/');
    return $root === '' ? '/mnt/papertrail-uploads' : $root;
}

/**
 * Returns the directory inside UPLOAD_DIR where uploaded book covers are stored.
 */
function getUploadedCoversDir(): string
{
    return getUploadRoot() . '/covers';
}

/**
 * Validates that an uploaded cover filename matches our safe hex-UUID format.
 */
function isValidUploadedImageName(string $name): bool
{
    return preg_match('/^[0-9a-f]{32}\.(?:jpg|png|webp)$/D', $name) === 1;
}

/**
 * Validates and persists an uploaded cover image into EFS UPLOAD_DIR with 0770/0660 permissions.
 *
 * @param array<string,mixed> $file Entry from $_FILES
 */
function storeUploadedCover(array $file, int $maxBytes = 2097152): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('File upload failed.');
    }

    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Invalid uploaded file.');
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('Uploaded image must be within the allowed size limit.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!is_string($mime) || !isset($extensions[$mime]) || @getimagesize($tmpPath) === false) {
        throw new RuntimeException('Only valid JPG, PNG, or WebP images are accepted.');
    }

    $coversDir = getUploadedCoversDir();
    if (!is_dir($coversDir) && !mkdir($coversDir, 0770, true) && !is_dir($coversDir)) {
        throw new RuntimeException('Could not initialize upload covers directory.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $destination = $coversDir . '/' . $filename;
    if (!move_uploaded_file($tmpPath, $destination)) {
        throw new RuntimeException('Unable to store uploaded image.');
    }

    @chmod($destination, 0660);

    return 'image.php?f=' . $filename;
}

/**
 * Deletes a runtime-uploaded cover stored under UPLOAD_DIR/covers.
 * Never touches baked-in images/book_covers assets or paths outside UPLOAD_DIR/covers.
 */
function deleteUploadedCover(?string $coverImageUrl): bool
{
    if (!is_string($coverImageUrl) || !str_starts_with($coverImageUrl, 'image.php?f=')) {
        return false;
    }

    $name = substr($coverImageUrl, strlen('image.php?f='));
    if (!isValidUploadedImageName($name)) {
        return false;
    }

    $path = getUploadedCoversDir() . '/' . $name;
    if (!is_file($path)) {
        return false;
    }

    return @unlink($path);
}
