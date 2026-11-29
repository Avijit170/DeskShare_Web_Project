<?php
/**
 * Uploader — Robust file upload handler for DeskShare.
 *
 * Enforces strict validation:
 *  1. Checks $_FILES error code === UPLOAD_ERR_OK
 *  2. Size check: strictly under 2 MB (UPLOAD_MAX_SIZE)
 *  3. Real MIME check via finfo_open(FILEINFO_MIME_TYPE): strictly image/jpeg or image/png
 *  4. Cryptographically secure random filename: bin2hex(random_bytes(16)) . '.' . $ext
 *  5. Cleans up old image/avatar file on replacement
 */
class Uploader {
    public const MAX_SIZE = 2097152; // 2 MB (2 * 1024 * 1024)

    public const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
    ];

    public const DIR_AVATARS = 'avatars';
    public const DIR_SPACES  = 'spaces';

    /**
     * Get the absolute path to the uploads directory.
     */
    public static function getUploadsDir(): string {
        $path = __DIR__ . '/../uploads';
        return realpath($path) ?: $path;
    }

    /**
     * Check if a file was provided in the upload request.
     */
    public static function hasFile(array|string $fileOrKey): bool {
        if (is_string($fileOrKey)) {
            return isset($_FILES[$fileOrKey]) &&
                   is_array($_FILES[$fileOrKey]) &&
                   isset($_FILES[$fileOrKey]['error']) &&
                   $_FILES[$fileOrKey]['error'] !== UPLOAD_ERR_NO_FILE;
        }
        return isset($fileOrKey['error']) && $fileOrKey['error'] !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * Upload an avatar image into uploads/avatars/
     *
     * @param array $file $_FILES['avatar'] array
     * @param string|null $oldFile Previous avatar filename to delete if replacement succeeds
     * @return string Generated filename (e.g. "a1b2c3d4...jpg")
     * @throws Exception on validation or filesystem failure
     */
    public static function uploadAvatar(array $file, ?string $oldFile = null): string {
        return self::processUpload($file, self::DIR_AVATARS, $oldFile);
    }

    /**
     * Upload a space image into uploads/spaces/
     *
     * @param array $file $_FILES['image'] array
     * @param string|null $oldFile Previous space image filename to delete if replacement succeeds
     * @return string Generated filename (e.g. "a1b2c3d4...jpg")
     * @throws Exception on validation or filesystem failure
     */
    public static function uploadSpaceImage(array $file, ?string $oldFile = null): string {
        return self::processUpload($file, self::DIR_SPACES, $oldFile);
    }

    /**
     * Generic upload processor for any registered upload subdirectory.
     *
     * @param array $file Single $_FILES entry
     * @param string $subdir 'avatars' or 'spaces'
     * @param string|null $oldFile Previous filename to delete on replacement
     * @return string New filename
     * @throws Exception
     */
    public static function processUpload(array $file, string $subdir, ?string $oldFile = null): string {
        // 1. Error code check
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

        // Validate tmp_name exists
        $tmpName = $file['tmp_name'] ?? '';
        if ($tmpName === '' || !file_exists($tmpName)) {
            throw new Exception('Uploaded temporary file not found on server.');
        }

        // 2. Size check: strictly under 2 MB (UPLOAD_MAX_SIZE)
        $maxSize = defined('UPLOAD_MAX_SIZE') ? UPLOAD_MAX_SIZE : self::MAX_SIZE;
        $fileSize = (int) ($file['size'] ?? 0);
        $realSize = (int) @filesize($tmpName);
        if ($fileSize > $maxSize || $realSize > $maxSize) {
            throw new Exception('File size exceeds the 2 MB limit.');
        }

        // 3. Real MIME check with finfo_open(FILEINFO_MIME_TYPE)
        // Strictly image/jpeg or image/png only. Extension alone must NOT be trusted!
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

        // 4. Generate cryptographically secure random filename
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;

        // Destination directory
        $baseDir = self::getUploadsDir();
        $targetDir = $baseDir . DIRECTORY_SEPARATOR . $subdir;
        if (!is_dir($targetDir)) {
            if (!mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                throw new Exception('Failed to create target upload directory.');
            }
        }

        $destination = $targetDir . DIRECTORY_SEPARATOR . $filename;

        // Move or copy file to destination
        if (is_uploaded_file($tmpName)) {
            if (!move_uploaded_file($tmpName, $destination)) {
                throw new Exception('Failed to save uploaded file to destination.');
            }
        } else {
            // Allows CLI testing where is_uploaded_file() is false
            if (!copy($tmpName, $destination)) {
                throw new Exception('Failed to save file to destination.');
            }
        }

        // Set safe file permissions
        @chmod($destination, 0644);

        // 5. Clean up old avatar/image file when replaced (if not null and file exists)
        if (!empty($oldFile)) {
            self::deleteFile($subdir, $oldFile);
        }

        return $filename;
    }

    /**
     * Delete an existing file from an upload subdirectory safely.
     * Prevents directory traversal attacks via basename().
     */
    public static function deleteFile(string $subdir, ?string $filename): bool {
        if (empty($filename)) {
            return false;
        }

        $safeName = basename($filename);
        // Protect system files & gitkeeps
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
