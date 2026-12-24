<?php
/**
 * Secure image upload for facility photos:
 *  - size limit, real MIME detection (finfo), image re-validation (getimagesize)
 *  - random file name (the user's name/extension is never trusted)
 *  - stored in uploads/facilities where script execution is disabled by .htaccess
 */
declare(strict_types=1);

final class UploadService
{
    private const ALLOWED = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @return string|null relative path (uploads/facilities/…) or null if no file was sent */
    public static function facilityImage(array $file): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (config('public_demo')) {
            throw new DomainException('Photo uploads are turned off in the online demo.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new DomainException('The photo could not be uploaded (error ' . (int) $file['error'] . ').');
        }
        if ($file['size'] > config('upload_max_bytes')) {
            throw new DomainException('The photo must be smaller than ' . round(config('upload_max_bytes') / 1048576, 1) . ' MB.');
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new DomainException('Invalid upload.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::ALLOWED[$mime]) || @getimagesize($file['tmp_name']) === false) {
            throw new DomainException('Only JPG, PNG or WebP images are allowed.');
        }
        $name = 'facility_' . random_token(12) . '.' . self::ALLOWED[$mime];
        $dir = WP_ROOT . '/uploads/facilities';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new DomainException('Upload folder is not writable.');
        }
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new DomainException('Could not save the photo. Check that uploads/facilities is writable.');
        }
        return 'uploads/facilities/' . $name;
    }

    public static function delete(?string $relative): void
    {
        if ($relative && preg_match('#^uploads/facilities/facility_[a-f0-9]{24}\.(jpg|png|webp)$#', $relative)) {
            @unlink(WP_ROOT . '/' . $relative);
        }
    }
}
