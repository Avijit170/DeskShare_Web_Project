<?php
namespace App\Core;

use Exception;

/**
 * Uploader — Robust file upload handler for DeskShare.
 */
class Uploader {
    public const MAX_SIZE = 2097152; // 2 MB (2 * 1024 * 1024)

    public const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
    ];

    public const DIR_AVATARS = 'avatars';
    public const DIR_SPACES  = 'spaces';

    public static function getUploadsDir(): string {
        $path = __DIR__ . '/../../uploads';
        return realpath($path) ?: $path;
    }

    public static function hasFile(array|string $fileOrKey): bool {
        if (is_string($fileOrKey)) {
            return isset($_FILES[$fileOrKey]) &&
                   is_array($_FILES[$fileOrKey]) &&
                   isset($_FILES[$fileOrKey]['error']) &&
                   $_FILES[$fileOrKey]['error'] !== UPLOAD_ERR_NO_FILE;
        }
        return isset($fileOrKey['error']) && $fileOrKey['error'] !== UPLOAD_ERR_NO_FILE;
    }

    public static function uploadAvatar(array $file, ?string $oldFile = null): string {
        return self::processUpload($file, self::DIR_AVATARS, $oldFile);
    }

    public static function uploadSpaceImage(array $file, ?string $oldFile = null): string {
        return self::processUpload($file, self::DIR_SPACES, $oldFile);
    }

    public static function processUpload(array $file, string $subdir, ?string $oldFile = null): string {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            $msg = match ($err) {
                UPLOAD_ERR_INI_SIZE,
                UPLOAD_ERR_FORM_SIZE => 'File exceeds maximum upload size (2 MB).',
                UPLOAD_ERR_PARTIAL   => 'File was only partially uploaded. Please try again.',
                UPLOAD_ERR_NO_FILE   => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR=> 'Server configuration error: missing temporary folder.',
                UPLOAD_ERR_CANT_WRITE=> 'Failed to write upload to server disk.',
                UPLOAD_ERR_EXTENSION => 'File upload stopped by PHP extension.',
                default              => 'Upload failed with error code: ' . $err,
            };
            throw new Exception($msg);
        }

        $tmpName = $file['tmp_name'] ?? '';
        if ($tmpName === '' || !file_exists($tmpName)) {
            throw new Exception('Uploaded temporary file not found on server.');
        }

        $maxSize  = defined('UPLOAD_MAX_SIZE') ? UPLOAD_MAX_SIZE : self::MAX_SIZE;
        $fileSize = (int) ($file['size'] ?? 0);
        $realSize = (int) @filesize($tmpName);
        if ($fileSize > $maxSize || $realSize > $maxSize) {
            throw new Exception('File size exceeds the 2 MB limit.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if (!$finfo) {
            throw new Exception('Server unable to determine file MIME type.');
        }
        $mime = finfo_file($finfo, $tmpName);
        if (PHP_VERSION_ID < 80500 && is_resource($finfo)) {
            @finfo_close($finfo);
        }
        unset($finfo);

        if (!array_key_exists($mime, self::ALLOWED_MIME_TYPES)) {
            throw new Exception('Invalid file type: strictly JPG and PNG images only.');
        }
        $ext = self::ALLOWED_MIME_TYPES[$mime];

        $filename = bin2hex(random_bytes(16)) . '.' . $ext;

        $baseDir   = self::getUploadsDir();
        $targetDir = $baseDir . DIRECTORY_SEPARATOR . $subdir;
        if (!is_dir($targetDir)) {
            if (!mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                throw new Exception('Failed to create target upload directory.');
            }
        }

        $destination = $targetDir . DIRECTORY_SEPARATOR . $filename;

        if (is_uploaded_file($tmpName)) {
            if (!move_uploaded_file($tmpName, $destination)) {
                throw new Exception('Failed to save uploaded file to destination.');
            }
        } else {
            if (!copy($tmpName, $destination)) {
                throw new Exception('Failed to save file to destination.');
            }
        }

        @chmod($destination, 0644);

        if (!empty($oldFile)) {
            self::deleteFile($subdir, $oldFile);
        }

        return $filename;
    }

    public static function deleteFile(string $subdir, ?string $filename): bool {
        if (empty($filename)) {
            return false;
        }

        $safeName = basename($filename);
        if ($safeName === '' || $safeName === '.' || $safeName === '..' || $safeName === '.gitkeep' || $safeName === '.htaccess') {
            return false;
        }

        $baseDir  = self::getUploadsDir();
        $filePath = $baseDir . DIRECTORY_SEPARATOR . $subdir . DIRECTORY_SEPARATOR . $safeName;

        if (is_file($filePath) && file_exists($filePath)) {
            return @unlink($filePath);
        }

        return false;
    }
}
