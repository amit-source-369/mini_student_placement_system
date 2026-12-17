<?php
/**
 * CampusHire — Notification Service (Hardening)
 *
 * Writes REAL notifications from domain events (controllers call notify()
 * inside their existing mutation paths — no fake UI-only rows) and serves
 * the per-role notification pages.
 *
 * De-duplication: an identical UNREAD notification (same user, title,
 * link) is not duplicated while still unread, so rapid repeated actions
 * (e.g. double POST) never spam the recipient.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

/**
 * Create a notification for a user (real domain events only).
 *
 * @param int    $userId  Recipient user id (users.id)
 * @param string $title   Short title (<= 200 chars, truncated)
 * @param string $message Body text
 * @param string $type    info | success | warning | danger
 * @param string $link    Optional in-app relative link (e.g. student/applications.php)
 * @return int|false notification id, or false on failure/duplicate
 */
function notify(int $userId, string $title, string $message, string $type = 'info', string $link = ''): int|false
{
    if ($userId <= 0) {
        return false;
    }

    $title   = mb_substr(trim($title), 0, 200);
    $message = trim($message);
    $type    = in_array($type, ['info', 'success', 'warning', 'danger'], true) ? $type : 'info';
    $link    = mb_substr(trim($link), 0, 255);

    if ($title === '' || $message === '') {
        return false;
    }

    $db = get_db();

    // De-dup: identical unread notification for the same user + title + link
    $stmt = $db->prepare(
        'SELECT id FROM notifications
          WHERE user_id = ? AND title = ? AND link = ? AND is_read = 0
          LIMIT 1'
    );
    $stmt->execute([$userId, $title, $link]);
    if ($stmt->fetch()) {
        return false;
    }

    $ins = $db->prepare(
        'INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)'
    );
    $ins->execute([$userId, $title, $message, $type, $link ?: null]);
    return (int)$db->lastInsertId();
}

/**
 * List the current user's notifications (ownership: user_id), newest first.
 *
 * @param int  $userId
 * @param bool $unreadOnly
 * @return array[]
 */
function list_notifications(int $userId, bool $unreadOnly = false): array
{
    $sql = 'SELECT * FROM notifications WHERE user_id = ?';
    if ($unreadOnly) {
        $sql .= ' AND is_read = 0';
    }
    $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 100';
    $stmt = get_db()->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/** Count unread notifications for the current user. */
function count_unread_notifications(int $userId): int
{
    $stmt = get_db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Mark one (or all) of the user's notifications as read.
 * Ownership: the WHERE user_id = ? clause makes cross-user marking impossible.
 *
 * @param int  $userId
 * @param int  $notificationId 0 = mark all
 * @return int affected rows
 */
function mark_notifications_read(int $userId, int $notificationId = 0): int
{
    $db = get_db();
    if ($notificationId > 0) {
        $stmt = $db->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND is_read = 0');
        $stmt->execute([$notificationId, $userId]);
    } else {
        $stmt = $db->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
    }
    return $stmt->rowCount();
}
