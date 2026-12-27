<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db_connect.php';

class LoginBranding {
    private const MAX_IMAGE_BYTES = 1048576;
    private const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public static function get(): array {
        $stmt = Database::getInstance()->prepare(
            'SELECT banner_text, image_data IS NOT NULL AS has_image FROM login_branding WHERE id = 1'
        );
        $stmt->execute();
        return $stmt->fetch() ?: ['banner_text' => '', 'has_image' => false];
    }

    public static function image(): ?array {
        $stmt = Database::getInstance()->prepare('SELECT image_data, image_mime FROM login_branding WHERE id = 1');
        $stmt->execute();
        $image = $stmt->fetch();
        if (!$image || $image['image_data'] === null || !in_array($image['image_mime'], self::IMAGE_TYPES, true)) {
            return null;
        }
        return $image;
    }

    public static function save($banner, array $upload, bool $removeImage): void {
        if (!is_string($banner) || !preg_match('//u', $banner) || preg_match_all('/./us', $banner) > 4000) {
            throw new InvalidArgumentException('Banner text must be valid UTF-8 and at most 4000 characters.');
        }
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        $image = null;
        $mime = null;
        if ($error !== UPLOAD_ERR_NO_FILE) {
            if ($removeImage) {
                throw new InvalidArgumentException('Choose an image to upload or remove the current image, not both.');
            }
            if ($error !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) ||
                !is_uploaded_file($upload['tmp_name']) || ($upload['size'] ?? 0) > self::MAX_IMAGE_BYTES) {
                throw new InvalidArgumentException('Image upload failed or exceeds 1 MB.');
            }
            $image = file_get_contents($upload['tmp_name']);
            if ($image === false || strlen($image) > self::MAX_IMAGE_BYTES) {
                throw new InvalidArgumentException('Unable to read the image or it exceeds 1 MB.');
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($image);
            $dimensions = @getimagesizefromstring($image);
            if (!in_array($mime, self::IMAGE_TYPES, true) || !$dimensions || $dimensions['mime'] !== $mime ||
                $dimensions[0] > 4096 || $dimensions[1] > 4096 || $dimensions[0] * $dimensions[1] > 10000000) {
                throw new InvalidArgumentException('Use a valid PNG, JPEG, GIF, or WebP image within 4096 pixels and 10 megapixels.');
            }
        }

        $db = Database::getInstance();
        $db->transaction(function () use ($db, $banner, $image, $mime, $removeImage) {
            $stmt = $db->prepare('INSERT INTO login_branding (id, banner_text) VALUES (1, ?) ON DUPLICATE KEY UPDATE banner_text = VALUES(banner_text)');
            $stmt->execute([$banner]);
            if ($image !== null || $removeImage) {
                $stmt = $db->prepare('UPDATE login_branding SET image_data = ?, image_mime = ? WHERE id = 1');
                $stmt->execute([$image, $mime]);
            }
        });
    }
}
