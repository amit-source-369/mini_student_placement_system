<?php
/**
 * CampusHire — College Student Placement Management System
 * Authentication & Role Authorization Guards
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

// ========================================================
// 1. Session State & Identity
// ========================================================

/**
 * Check if the visitor is currently authenticated.
 *
 * @return bool
 */
function is_logged_in(): bool {
    return !empty($_SESSION['user']['id']) && !empty($_SESSION['user']['role']);
}

/**
 * Retrieve the current authenticated user session array.
 *
 * @return array|null
 */
function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

/**
 * Retrieve the current authenticated user ID.
 *
 * @return int|null
 */
function current_user_id(): ?int {
    return isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
}

/**
 * Retrieve the role of the authenticated user ('admin', 'student', 'company').
 *
 * @return string|null
 */
function current_user_role(): ?string {
    return $_SESSION['user']['role'] ?? null;
}

/**
 * Alias for current_user_role().
 *
 * @return string|null
 */
function current_role(): ?string {
    return current_user_role();
}

/**
 * Check if the authenticated user is an Administrator.
 *
 * @return bool
 */
function is_admin(): bool {
    return current_user_role() === 'admin';
}

/**
 * Check if the authenticated user is a Student.
 *
 * @return bool
 */
function is_student(): bool {
    return current_user_role() === 'student';
}

/**
 * Check if the authenticated user is a Company / Recruiter.
 *
 * @return bool
 */
function is_company(): bool {
    return current_user_role() === 'company';
}

// ========================================================
// 2. Authentication Actions
// ========================================================

/**
 * Authenticate a user and persist session context.
 *
 * @param array $user Database record from `users` table
 * @param string $roleName Role string ('admin', 'student', 'company')
 * @param array $profileData Optional associated record from `students` or `companies`
 * @return void
 */
function login_user(array $user, string $roleName, array $profileData = []): void {
    // Regenerate session ID to prevent session fixation attacks if headers not sent
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['user'] = [
        'id'         => (int)$user['id'],
        'role_id'    => (int)$user['role_id'],
        'role'       => $roleName,
        'email'      => $user['email'],
        'status'     => $user['status'],
        'profile_id' => !empty($profileData['id']) ? (int)$profileData['id'] : null,
        'name'       => $profileData['name'] 
                        ?? (trim(($profileData['first_name'] ?? '') . ' ' . ($profileData['last_name'] ?? '')) ?: $user['email'])
    ];
}

/**
 * Terminate the user session securely.
 *
 * @return void
 */
function logout_user(): void {
    $_SESSION = [];

    if (ini_get('session.use_cookies') && !headers_sent()) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

// ========================================================
// 3. Role Guards & Route Protection
// ========================================================

/**
 * Resolve the landing dashboard URL for a given role.
 *
 * @param string|null $role
 * @return string
 */
function get_role_dashboard_url(?string $role = null): string {
    $role = $role ?? current_user_role();
    switch ($role) {
        case 'admin':
            return 'admin/dashboard.php';
        case 'student':
            return 'student/dashboard.php';
        case 'company':
            return 'company/dashboard.php';
        default:
            return 'login.php';
    }
}

/**
 * Guard requiring that the user must be logged in.
 *
 * @param string $redirect Target login route
 * @return void
 */
function require_login(string $redirect = 'login.php'): void {
    if (!is_logged_in()) {
        redirect_with_message($redirect, 'warning', 'Please sign in to access this section.');
    }
}

/**
 * Guard requiring that the user has one of the allowed roles.
 *
 * @param string|array $allowedRoles Single role string or array of permitted roles
 * @param string $fallbackRedirect
 * @return void
 */
function require_role($allowedRoles, string $fallbackRedirect = 'login.php'): void {
    require_login($fallbackRedirect);

    $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];
    $currentRole = current_user_role();

    if (!in_array($currentRole, $roles, true)) {
        // Redirect to the user's appropriate workspace dashboard with warning
        $dashboard = get_role_dashboard_url($currentRole);
        redirect_with_message($dashboard, 'danger', 'You do not have permission to access that area.');
    }
}

// ========================================================
// 4. Business Rule Guard Lookups
// ========================================================

/**
 * Verify whether a student's application capability is frozen.
 * Decision 2: Applications are frozen only if an official offer is confirmed/accepted.
 *
 * @param int $studentId
 * @return bool
 */
function is_student_application_frozen(int $studentId): bool {
    $db = get_db();
    $stmt = $db->prepare('SELECT is_application_frozen FROM students WHERE id = ?');
    $stmt->execute([$studentId]);
    $result = $stmt->fetchColumn();
    return (bool)$result;
}

/**
 * Verify whether a company has been approved by the Placement Cell / Admin.
 * Decision 1: Companies cannot post or publish drives until approval_status = 'approved'.
 *
 * @param int $companyId
 * @return bool
 */
function is_company_approved(int $companyId): bool {
    $db = get_db();
    $stmt = $db->prepare('SELECT approval_status FROM companies WHERE id = ?');
    $stmt->execute([$companyId]);
    $status = $stmt->fetchColumn();
    return $status === 'approved';
}

/**
 * Retrieve student profile details by user ID.
 *
 * @param int $userId
 * @return array|null
 */
function get_student_by_user_id(int $userId): ?array {
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM students WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $data = $stmt->fetch();
    return $data ?: null;
}

/**
 * Retrieve company profile details by user ID.
 *
 * @param int $userId
 * @return array|null
 */
function get_company_by_user_id(int $userId): ?array {
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM companies WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $data = $stmt->fetch();
    return $data ?: null;
}
