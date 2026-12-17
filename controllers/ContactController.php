<?php
/**
 * CampusHire — College Student Placement Management System
 * ContactController — Public Landing Page Contact Form Handling
 *
 * Persists visitor inquiries into the `contact_messages` table
 * (status defaults to 'unread' for the Placement Cell inbox).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

class ContactController
{
    /** Maximum accepted lengths (mirror the schema columns). */
    private const MAX_NAME    = 100;
    private const MAX_EMAIL   = 191;
    private const MAX_SUBJECT = 200;

    /**
     * Validate and persist a contact inquiry.
     *
     * @param array $post Expected keys: name, email, subject, message
     * @return array ['ok' => bool, 'errors' => string[]]
     */
    public static function submit(array $post): array
    {
        $name    = sanitize_input($post['name'] ?? '');
        $email   = sanitize_email($post['email'] ?? '');
        $subject = sanitize_input($post['subject'] ?? '');
        $message = sanitize_input($post['message'] ?? '');

        $errors = [];

        if ($name === '')                        $errors[] = 'Your name is required.';
        if (mb_strlen($name) > self::MAX_NAME)   $errors[] = 'Name must be ' . self::MAX_NAME . ' characters or fewer.';
        if ($email === '')                       $errors[] = 'Email address is required.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if ($subject === '')                     $errors[] = 'Subject is required.';
        if (mb_strlen($subject) > self::MAX_SUBJECT) $errors[] = 'Subject must be ' . self::MAX_SUBJECT . ' characters or fewer.';
        if ($message === '')                     $errors[] = 'Message is required.';
        if ($message !== '' && mb_strlen($message) < 10) $errors[] = 'Message must be at least 10 characters.';

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        try {
            $db   = get_db();
            $stmt = $db->prepare(
                'INSERT INTO contact_messages (name, email, subject, message, status)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$name, $email, $subject, $message, 'unread']);
        } catch (PDOException $e) {
            return ['ok' => false, 'errors' => ['Could not save your message right now. Please try again.']];
        }

        return ['ok' => true, 'errors' => []];
    }
}
