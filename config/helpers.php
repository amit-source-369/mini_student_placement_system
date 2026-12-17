<?php
/**
 * CampusHire — College Student Placement Management System
 * Core Security, Sanitization, CSRF, and UI Helpers
 */

require_once __DIR__ . '/config.php';

// ========================================================
// 1. Sanitization & Escaping
// ========================================================

/**
 * Escapes HTML output to prevent Cross-Site Scripting (XSS).
 *
 * @param mixed $value
 * @return string
 */
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Recursively trims and cleans user string input.
 *
 * @param mixed $data
 * @return mixed
 */
function sanitize_input($data) {
    if (is_array($data)) {
        return array_map('sanitize_input', $data);
    }
    return is_string($data) ? trim(strip_tags($data)) : $data;
}

/**
 * Sanitize and validate email address.
 *
 * @param string $email
 * @return string
 */
function sanitize_email(string $email): string {
    return filter_var(trim($email), FILTER_SANITIZE_EMAIL);
}

// ========================================================
// 2. CSRF Token Protection
// ========================================================

/**
 * Generates a cryptographically secure CSRF token.
 *
 * @return string
 */
function generate_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Retrieve the current CSRF token, creating one if not set.
 *
 * @return string
 */
function get_csrf_token(): string {
    return generate_csrf_token();
}

/**
 * Output an HTML hidden input field containing the CSRF token.
 *
 * @return string
 */
function csrf_field(): string {
    $token = get_csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . e($token) . '">';
}

/**
 * Verify submitted CSRF token against session token.
 *
 * @param string|null $token Submitted token; defaults to $_POST['csrf_token']
 * @return bool
 */
function verify_csrf_token(?string $token = null): bool {
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    }

    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

// ========================================================
// 3. Flash Notifications
// ========================================================

/**
 * Set a one-time flash notification message.
 *
 * @param string $type success | warning | danger | info
 * @param string $message
 */
function set_flash(string $type, string $message): void {
    if (!isset($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }
    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message
    ];
}

/**
 * Check if there are any flash messages stored.
 *
 * @return bool
 */
function has_flashes(): bool {
    return !empty($_SESSION['flash_messages']);
}

/**
 * Retrieve and clear all stored flash messages.
 *
 * @return array
 */
function get_flashes(): array {
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Render flash messages as styled HTML alert elements.
 *
 * @return string
 */
function render_flash_messages(): string {
    $flashes = get_flashes();
    if (empty($flashes)) {
        return '';
    }

    $html = '<div class="flash-container mb-4">';
    foreach ($flashes as $flash) {
        $type = e($flash['type']);
        $msg  = e($flash['message']);
        $html .= "<div class=\"alert alert-{$type} rounded-md p-4 mb-2 flex items-center justify-between\" role=\"alert\">";
        $html .= "<span>{$msg}</span>";
        $html .= '<button type="button" class="alert-close ml-4 text-sm font-semibold" onclick="this.parentElement.remove();">&times;</button>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

// ========================================================
// 4. URL & Redirection
// ========================================================

/**
 * Generate an absolute URL for application paths.
 *
 * @param string $path
 * @return string
 */
function url(string $path = ''): string {
    $path = ltrim($path, '/');
    return rtrim(BASE_URL, '/') . ($path !== '' ? '/' . $path : '');
}

/**
 * Perform an HTTP redirect to a designated route.
 *
 * @param string $path
 * @return void
 */
function redirect(string $path): void {
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
        $target = $path;
    } else {
        $target = url($path);
    }

    header("Location: {$target}");
    exit;
}

/**
 * Store a flash message and immediately redirect.
 *
 * @param string $path
 * @param string $type
 * @param string $message
 * @return void
 */
function redirect_with_message(string $path, string $type, string $message): void {
    set_flash($type, $message);
    redirect($path);
}

/**
 * Deadline urgency badge per DESIGN.md (amber = approaching slot deadlines).
 * Server-side derived from the stored deadline — never from client input.
 *
 * @param string|null $deadline Datetime string
 * @return string HTML badge ('' when no deadline or already passed)
 */
function deadline_urgency_badge(?string $deadline): string {
    if (!$deadline) return '';
    $ts = strtotime($deadline);
    if ($ts === false || $ts < time()) return '';
    $hours = ($ts - time()) / 3600;
    if ($hours <= 48) {
        return '<span class="badge badge-danger" title="Deadline ' . e(format_datetime($deadline)) . '">⏳ Closes in ' . ceil($hours) . 'h</span>';
    }
    if ($hours <= 24 * 7) {
        return '<span class="badge badge-warning" title="Deadline ' . e(format_datetime($deadline)) . '">⏳ ' . ceil($hours / 24) . 'd left</span>';
    }
    return '<span class="badge badge-neutral" title="Deadline ' . e(format_datetime($deadline)) . '">⏳ ' . ceil($hours / 24) . 'd left</span>';
}

// ========================================================
// 5. Date & Number Formatting
// ========================================================

/**
 * Format a date string into a standard readable format.
 *
 * @param string|null $dateString
 * @param string $format
 * @return string
 */
function format_date(?string $dateString, string $format = 'd M Y'): string {
    if (!$dateString) {
        return '—';
    }
    $timestamp = strtotime($dateString);
    return $timestamp ? date($format, $timestamp) : '—';
}

/**
 * Format a datetime string.
 *
 * @param string|null $dateTimeString
 * @param string $format
 * @return string
 */
function format_datetime(?string $dateTimeString, string $format = 'd M Y, h:i A'): string {
    if (!$dateTimeString) {
        return '—';
    }
    $timestamp = strtotime($dateTimeString);
    return $timestamp ? date($format, $timestamp) : '—';
}

/**
 * Human-friendly relative time ("2 hours ago", "Just now").
 *
 * @param string|null $dateTimeString
 * @return string
 */
function time_ago(?string $dateTimeString): string {
    if (!$dateTimeString) {
        return '—';
    }
    $time = strtotime($dateTimeString);
    if (!$time) {
        return '—';
    }

    $diff = time() - $time;
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hr' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('d M Y', $time);
    }
}

// ========================================================
// 6. UI Status Badge Helpers (Aligned with DESIGN.md)
// ========================================================

/**
 * Render standard pill badges for status metadata.
 *
 * @param string $status
 * @return string
 */
function status_badge(string $status): string {
    $statusMap = [
        'active'           => ['class' => 'badge-success', 'label' => 'Active'],
        'approved'         => ['class' => 'badge-success', 'label' => 'Approved'],
        'accepted'         => ['class' => 'badge-success', 'label' => 'Accepted'],
        'placed'           => ['class' => 'badge-success', 'label' => 'Placed'],
        'shortlisted'      => ['class' => 'badge-success', 'label' => 'Shortlisted'],
        'pending'          => ['class' => 'badge-warning', 'label' => 'Pending Approval'],
        'pending_approval' => ['class' => 'badge-warning', 'label' => 'Pending Approval'],
        'in_progress'      => ['class' => 'badge-warning', 'label' => 'Under Review'],
        'scheduled'        => ['class' => 'badge-info',    'label' => 'Scheduled'],
        'closed'           => ['class' => 'badge-neutral', 'label' => 'Closed'],
        'withdrawn'        => ['class' => 'badge-neutral', 'label' => 'Withdrawn'],
        'inactive'         => ['class' => 'badge-neutral', 'label' => 'Inactive'],
        'rejected'         => ['class' => 'badge-danger',  'label' => 'Rejected'],
        'failed'           => ['class' => 'badge-danger',  'label' => 'Failed'],
        'cancelled'        => ['class' => 'badge-danger',  'label' => 'Cancelled']
    ];

    $key = strtolower(trim($status));
    $badge = $statusMap[$key] ?? ['class' => 'badge-neutral', 'label' => ucfirst($status)];

    return sprintf(
        '<span class="badge %s label-sm">%s</span>',
        e($badge['class']),
        e($badge['label'])
    );
}

/**
 * Render application pipeline stage label.
 *
 * @param string $stage
 * @return string
 */
function stage_label(string $stage): string {
    $stages = [
        'applied'             => 'Applied',
        'assessment'          => 'OA / Assessment',
        'technical_interview' => 'Technical Round',
        'hr_interview'        => 'HR Round',
        'selected'            => 'Selected',
        'rejected'            => 'Not Selected',
        'withdrawn'           => 'Withdrawn'
    ];
    return $stages[$stage] ?? ucwords(str_replace('_', ' ', $stage));
}

// ========================================================
// 7. Student Profile Completeness Calculator
// ========================================================

/**
 * Calculate profile completion percentage based on profile fields.
 *
 * @param array $student
 * @return int 0 to 100
 */
function calculate_profile_completion(array $student): int {
    $weightedFields = [
        'first_name'        => 5,
        'last_name'         => 5,
        'phone'             => 10,
        'gender'            => 5,
        'dob'               => 5,
        'roll_number'       => 10,
        'department'        => 10,
        'degree'            => 5,
        'batch_year'        => 5,
        'cgpa'              => 10,
        'tenth_percentage'  => 5,
        'twelfth_percentage'=> 5,
        'skills'            => 10,
        'resume_path'       => 10
    ];

    $total = 0;
    foreach ($weightedFields as $field => $weight) {
        if (!empty($student[$field])) {
            $total += $weight;
        }
    }

    return min(100, max(0, $total));
}
