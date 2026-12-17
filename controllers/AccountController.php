<?php
/**
 * CampusHire — AccountController — Password Management (Hardening)
 *
 * Shared by all three roles' settings pages (change password) and the
 * public forgot/reset flow (Decision 5).
 *
 * RESET TOKEN MODEL (uses the existing `password_resets` table):
 *   - The RAW 64-hex token is generated with random_bytes and is delivered
 *     ONLY inside the local mail outbox link (includes/mail.php).
 *   - The database stores ONLY a SHA-256 hash of the token — a database
 *    read never yields a usable reset link.
 *   - Tokens expire (60 minutes), are SINGLE-USE (used flag + consumed on
 *     success), and requesting a new reset invalidates all prior unused
 *     tokens for that email.
 *   - No account enumeration: requestPasswordReset() returns the same
 *     neutral result whether or not the email exists.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mail.php';

class AccountController
{
    private const RESET_TTL_MINUTES = 60;

    // =====================================================
    // CHANGE PASSWORD (all roles — settings pages)
    // =====================================================

    /**
     * Change the authenticated user's password.
     *
     * @param int    $userId   Session user id
     * @param string $current  Current (plaintext) password — required
     * @param string $new      New password (min 8 chars, matches auth rules)
     * @param string $confirm  Confirmation — must match $new
     * @return array ['ok' => bool, 'errors' => string[]]
     */
    public static function changePassword(int $userId, string $current, string $new, string $confirm): array
    {
        $errors = [];

        if ($current === '') $errors[] = 'Current password is required.';
        if (strlen($new) < 8) $errors[] = 'New password must be at least 8 characters.';
        if ($new !== $confirm) $errors[] = 'New password and confirmation do not match.';

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $db   = get_db();
        $stmt = $db->prepare('SELECT id, password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($current, $user['password_hash'])) {
            $errors[] = 'Your current password is incorrect.';
            return ['ok' => false, 'errors' => $errors];
        }

        if (password_verify($new, $user['password_hash'])) {
            $errors[] = 'New password must be different from the current password.';
            return ['ok' => false, 'errors' => $errors];
        }

        $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $userId]);

        // Invalidate any pending reset tokens once the password is changed
        $db->prepare("UPDATE password_resets SET used = 1 WHERE email = (SELECT email FROM users WHERE id = ?) AND used = 0")
           ->execute([$userId]);

        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // FORGOT PASSWORD — TOKEN REQUEST (Decision 5)
    // =====================================================

    /**
     * Request a password reset.
     *
     * ALWAYS returns a neutral result — the response never reveals whether
     * the account exists. When the account does exist, a single-use token
     * is created and its link delivered to the local mail outbox.
     *
     * @param string $email
     * @return array ['ok' => bool, 'errors' => string[]]  (neutral on purpose)
     */
    public static function requestPasswordReset(string $email): array
    {
        $email = sanitize_email($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            // Same neutral message as the not-found path (no enumeration)
            return ['ok' => true, 'errors' => []];
        }

        $db   = get_db();
        $stmt = $db->prepare('SELECT id, email FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['ok' => true, 'errors' => []]; // neutral — do not reveal
        }

        // Invalidate all previous unused tokens for this email
        $db->prepare('UPDATE password_resets SET used = 1 WHERE email = ? AND used = 0')
           ->execute([$email]);

        // Create the single-use token; store only its SHA-256 hash
        $rawToken   = bin2hex(random_bytes(32));
        $tokenHash  = hash('sha256', $rawToken);
        $expiresAt  = date('Y-m-d H:i:s', time() + self::RESET_TTL_MINUTES * 60);

        $db->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)')
           ->execute([$email, $tokenHash, $expiresAt]);

        $link = url('reset-password.php?token=' . $rawToken . '&email=' . urlencode($email));
        LocalMail::send(
            $email,
            'CampusHire password reset',
            "A password reset was requested for your CampusHire account ({$email}).\r\n\r\n" .
            "Open this one-time link within " . self::RESET_TTL_MINUTES . " minutes to choose a new password:\r\n\r\n" .
            $link . "\r\n\r\n" .
            "If you did not request this, you can safely ignore this message — the link expires on its own\r\n" .
            "and can be used only once."
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Validate a reset token (hash lookup, expiry, single-use).
     *
     * @return array ['valid' => bool, 'error' => ?string, 'email' => ?string]
     */
    public static function validateResetToken(string $rawToken, string $email): array
    {
        $rawToken = trim($rawToken);
        $email    = sanitize_email($email);

        if ($rawToken === '' || $email === '' || !ctype_xdigit($rawToken) || strlen($rawToken) !== 64) {
            return ['valid' => false, 'error' => 'This password reset link is invalid.', 'email' => null];
        }

        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT id, email, expires_at, used
               FROM password_resets
              WHERE email = ? AND token = ?
              ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$email, hash('sha256', $rawToken)]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['valid' => false, 'error' => 'This password reset link is invalid.', 'email' => null];
        }
        if ((int)$row['used'] === 1) {
            return ['valid' => false, 'error' => 'This password reset link has already been used.', 'email' => null];
        }
        if (strtotime($row['expires_at']) < time()) {
            return ['valid' => false, 'error' => 'This password reset link has expired. Please request a new one.', 'email' => null];
        }

        return ['valid' => true, 'error' => null, 'email' => (string)$row['email']];
    }

    /**
     * Complete a password reset: consume the token, set the new BCrypt
     * hash, and (single transaction) mark the token used.
     *
     * @return array ['ok' => bool, 'errors' => string[]]
     */
    public static function resetPassword(string $rawToken, string $email, string $new, string $confirm): array
    {
        $errors = [];
        if (strlen($new) < 8)      $errors[] = 'New password must be at least 8 characters.';
        if ($new !== $confirm)     $errors[] = 'New password and confirmation do not match.';
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $check = self::validateResetToken($rawToken, $email);
        if (!$check['valid']) {
            return ['ok' => false, 'errors' => [$check['error']]];
        }

        $db = get_db();
        $db->beginTransaction();
        try {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);

            // Single-use consumption is part of the same transaction as the
            // password update — a failure rolls both back.
            $upd = $db->prepare(
                'UPDATE password_resets SET used = 1
                  WHERE email = ? AND token = ? AND used = 0 AND expires_at > NOW()'
            );
            $upd->execute([$check['email'], hash('sha256', $rawToken)]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('Token already consumed.');
            }

            $db->prepare('UPDATE users SET password_hash = ? WHERE email = ?')
               ->execute([$hash, $check['email']]);

            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            return ['ok' => false, 'errors' => ['This password reset link is invalid or has already been used.']];
        }

        return ['ok' => true, 'errors' => []];
    }
}
