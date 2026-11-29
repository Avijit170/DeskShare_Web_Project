<?php
/**
 * upload_helper.php — Helper wrapper for Uploader class.
 */
require_once __DIR__ . '/../classes/Uploader.php';

if (!function_exists('upload_avatar')) {
    function upload_avatar(array $file, ?string $oldFile = null): string {
        return Uploader::uploadAvatar($file, $oldFile);
    }
}

if (!function_exists('upload_space_image')) {
    function upload_space_image(array $file, ?string $oldFile = null): string {
        return Uploader::uploadSpaceImage($file, $oldFile);
    }
}
