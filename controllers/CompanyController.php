<?php
/**
 * CampusHire — College Student Placement Management System
 * CompanyController — Company Profile Management & Logo Upload
 *
 * OWNERSHIP RULE: every read/write is scoped to the authenticated
 * company's own row via `user_id` taken from the session — never from
 * request input. A company can never read or modify another company's
 * record through this controller.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

class CompanyController
{
    /**
     * Fetch the authenticated company's own profile row.
     *
     * @param int $userId Session user id
     * @return array|null
     */
    public static function getOwnCompany(int $userId): ?array
    {
        $db   = get_db();
        $stmt = $db->prepare('SELECT * FROM companies WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Update the authenticated company's own profile fields.
     *
     * Expected $post keys: name, industry, website, location,
     * contact_person, contact_phone, description
     *
     * @param int   $userId Session user id (ownership scope)
     * @param array $post
     * @return array ['ok' => bool, 'errors' => string[]]
     */
    public static function updateProfile(int $userId, array $post): array
    {
        $name          = sanitize_input($post['name'] ?? '');
        $industry      = sanitize_input($post['industry'] ?? '');
        $website       = sanitize_input($post['website'] ?? '');
        $location      = sanitize_input($post['location'] ?? '');
        $contactPerson = sanitize_input($post['contact_person'] ?? '');
        $contactPhone  = sanitize_input($post['contact_phone'] ?? '');
        $description   = sanitize_input($post['description'] ?? '');

        $errors = [];

        if ($name === '') $errors[] = 'Company name is required.';
        if (mb_strlen($name) > 150) $errors[] = 'Company name must be 150 characters or fewer.';
        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            $errors[] = 'Please enter a valid website URL (include https://).';
        }
        if ($contactPhone !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $contactPhone)) {
            $errors[] = 'Please enter a valid contact phone number.';
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        try {
            $db   = get_db();
            $stmt = $db->prepare(
                'UPDATE companies
                    SET name = ?, industry = ?, website = ?, location = ?,
                        contact_person = ?, contact_phone = ?, description = ?
                  WHERE user_id = ?'
            );
            $stmt->execute([
                $name, $industry ?: null, $website ?: null, $location ?: null,
                $contactPerson ?: null, $contactPhone ?: null, $description ?: null,
                $userId,
            ]);
        } catch (PDOException $e) {
            return ['ok' => false, 'errors' => ['Could not update your profile right now. Please try again.']];
        }

        // Keep the session display name in sync with the company name
        if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'company') {
            $_SESSION['user']['name'] = $name;
        }

        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // LOGO UPLOAD
    // =====================================================

    /**
     * Validate an uploaded logo file (pure check — safe to unit test).
     *
     * @param array $file One element of $_FILES
     * @return string[] Validation error list (empty = valid)
     */
    public static function validateLogoFile(array $file): array
    {
        $errors = [];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Please choose a logo file to upload.';
            return $errors;
        }

        if (($file['size'] ?? 0) <= 0) {
            $errors[] = 'The selected file is empty.';
            return $errors;
        }

        if ($file['size'] > MAX_UPLOAD_SIZE_BYTES) {
            $errors[] = 'Logo must be ' . (MAX_UPLOAD_SIZE_BYTES / 1024 / 1024) . ' MB or smaller.';
        }

        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            $errors[] = 'Logo must be a JPG, PNG, or WebP file.';
        }

        // Real MIME sniffing — never trust the client-supplied type
        $allowedMime = ALLOWED_IMAGE_MIME_TYPES;
        $mime = '';
        if (is_readable($file['tmp_name'] ?? '')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string)$finfo->file($file['tmp_name']);
        }
        if (!in_array($mime, $allowedMime, true)) {
            $errors[] = 'The file content is not a valid image (JPG, PNG, or WebP required).';
        }

        return $errors;
    }

    /**
     * Persist a validated logo upload for the authenticated company.
     * Generates a random filename, stores it under uploads/logos/, and
     * removes the previous logo file.
     *
     * @param int   $userId Session user id (ownership scope)
     * @param array $file   One element of $_FILES
     * @return array ['ok' => bool, 'errors' => string[], 'path' => ?string]
     */
    public static function uploadLogo(int $userId, array $file): array
    {
        $errors = self::validateLogoFile($file);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'path' => null];
        }

        if (!is_dir(LOGO_UPLOAD_DIR)) {
            @mkdir(LOGO_UPLOAD_DIR, 0755, true);
        }

        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $name = 'logo_u' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = LOGO_UPLOAD_DIR . $name;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return ['ok' => false, 'errors' => ['Could not store the uploaded logo. Please try again.'], 'path' => null];
        }

        // Remove the previous logo file to avoid orphaned uploads
        $db   = get_db();
        $stmt = $db->prepare('SELECT logo_path FROM companies WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $oldPath = (string)($stmt->fetchColumn() ?: '');
        if ($oldPath !== '') {
            $oldFile = ROOT_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPath);
            if (strpos($oldPath, 'uploads/logos/') === 0 && is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        $relativePath = 'uploads/logos/' . $name;
        $stmt = $db->prepare('UPDATE companies SET logo_path = ? WHERE user_id = ?');
        $stmt->execute([$relativePath, $userId]);

        return ['ok' => true, 'errors' => [], 'path' => $relativePath];
    }
}
