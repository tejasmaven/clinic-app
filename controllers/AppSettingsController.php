<?php

class AppSettingsController {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->ensureSettingsTable();
    }

    private function ensureSettingsTable(): void {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )"
        );
    }

    public function getSiteName(): string {
        $stmt = $this->pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'site_name' LIMIT 1");
        $stmt->execute();
        $siteName = trim((string) $stmt->fetchColumn());

        return $siteName !== '' ? $siteName : 'Hiral Physiotherapy Clinic';
    }

    public function updateSiteName(string $siteName): string {
        $siteName = trim($siteName);

        if ($siteName === '') {
            return 'Site name is required.';
        }

        if (strlen($siteName) > 120) {
            return 'Site name must be 120 characters or fewer.';
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO app_settings (setting_key, setting_value)
             VALUES ('site_name', ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
        $stmt->execute([$siteName]);

        return 'Site name updated successfully.';
    }

    public function updateLogo(array $file): string {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Please select a JPG or PNG logo to upload.';
        }

        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return 'Logo upload failed. Please try again.';
        }

        $extension = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            return 'Logo must have a .jpg, .jpeg, or .png filename.';
        }

        $tmpName = $file['tmp_name'] ?? '';
        if (!is_uploaded_file($tmpName)) {
            return 'Invalid logo upload.';
        }

        $imageInfo = @getimagesize($tmpName);
        $mime = $imageInfo['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return 'Logo must be a valid JPG or PNG image.';
        }

        $targetPath = __DIR__ . '/../assets/logo.jpg';
        if ($mime === 'image/png') {
            if (!function_exists('imagecreatefrompng') || !function_exists('imagejpeg')) {
                return 'PNG logos require the PHP GD extension. Please upload a JPG image instead.';
            }

            $image = @imagecreatefrompng($tmpName);
            if ($image === false) {
                return 'Logo must be a valid JPG or PNG image.';
            }

            // JPEG has no transparency; composite the PNG on a white background.
            $background = imagecreatetruecolor(imagesx($image), imagesy($image));
            if ($background === false) {
                imagedestroy($image);
                return 'Logo could not be processed.';
            }
            $white = imagecolorallocate($background, 255, 255, 255);
            imagefill($background, 0, 0, $white);
            imagecopy($background, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
            $saved = imagejpeg($background, $targetPath, 90);
            imagedestroy($background);
            imagedestroy($image);

            if (!$saved) {
                return 'Logo could not be saved. Please check file permissions for the assets folder.';
            }

            return 'Logo updated successfully.';
        }

        if (!move_uploaded_file($tmpName, $targetPath)) {
            return 'Logo could not be saved. Please check file permissions for the assets folder.';
        }

        return 'Logo updated successfully.';
    }
}
