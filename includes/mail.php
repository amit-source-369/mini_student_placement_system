<?php
/**
 * CampusHire — Local Mail Outbox (Decision 5 delivery mechanism)
 *
 * CampusHire deliberately uses NO third-party email API (PRD §16 / TRD §19;
 * AGENTS.md Decision 5). On this local XAMPP deployment there is also no
 * configured MTA, so password-reset messages are delivered to a LOCAL FILE
 * OUTBOX: one `.txt` message per email under `storage/mail/`.
 *
 * DEV/ADMIN RETRIEVAL: open `storage/mail/` and read the newest message —
 * it contains the password-reset link. This mechanism is appropriate only
 * for the local/dev deployment; a production deployment would replace
 * `LocalMail::send()` with a real transport (the rest of the reset flow is
 * transport-agnostic and would not change).
 *
 * Security notes:
 *  - Outbox files contain a ONE-TIME reset link; files are plain text under
 *    the project root (NOT under the web-served htdocs doc root in a normal
 *    install — here htdocs IS the root, so storage/.htaccess denies access).
 *  - The raw token exists ONLY in the outbox message; the database stores a
 *    SHA-256 hash of the token (see AccountController::requestPasswordReset).
 */

require_once __DIR__ . '/../config/config.php';

class LocalMail
{
    /** Directory holding outbound messages. */
    public static function outboxDir(): string
    {
        $dir = ROOT_DIR . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'mail';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Deliver a message to the local outbox.
     *
     * @param string $to      Recipient email
     * @param string $subject Subject line
     * @param string $body    Plain-text body
     * @return string|false   Written file path, or false on failure
     */
    public static function send(string $to, string $subject, string $body)
    {
        $to       = trim($to);
        $subject  = trim($subject);
        if ($to === '' || $subject === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $stamp    = date('Ymd_His');
        $safeTo   = preg_replace('/[^a-z0-9._@-]/i', '_', $to);
        $filename = $stamp . '_' . $safeTo . '_' . bin2hex(random_bytes(3)) . '.txt';
        $path     = self::outboxDir() . DIRECTORY_SEPARATOR . $filename;

        $content =
            "CampusHire — local mail outbox (dev delivery)\r\n" .
            "=============================================\r\n" .
            'To:      ' . $to . "\r\n" .
            'Subject: ' . $subject . "\r\n" .
            'Date:    ' . date('r') . "\r\n" .
            "=============================================\r\n\r\n" .
            $body . "\r\n";

        return file_put_contents($path, $content, LOCK_EX) !== false ? $path : false;
    }

    /** Test/dev helper: count messages currently in the outbox. */
    public static function count(): int
    {
        $files = glob(self::outboxDir() . DIRECTORY_SEPARATOR . '*.txt') ?: [];
        return count($files);
    }
}
