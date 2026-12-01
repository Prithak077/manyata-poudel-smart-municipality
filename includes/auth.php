<?php
/**
 * Authentication and role-based access control.
 */

/** The logged-in user with profile details, or null. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['user_id'])) {
        $row = q_one('SELECT u.id, u.email, u.role, u.is_active,
                             c.id AS citizen_id, c.full_name AS citizen_name, c.phone AS citizen_phone,
                             a.id AS admin_id, a.full_name AS admin_name, a.designation, a.is_super
                      FROM users u
                      LEFT JOIN citizens c ON c.user_id = u.id
                      LEFT JOIN administrators a ON a.user_id = u.id
                      WHERE u.id = ?', [$_SESSION['user_id']]);
        if ($row && (int) $row['is_active'] === 1) {
            $row['name'] = $row['role'] === 'admin' ? $row['admin_name'] : $row['citizen_name'];
            $user = $row;
        } else {
            // account removed or deactivated while logged in
            logout_user();
            flash('danger', 'Your account is not active. Please contact the municipality office.');
        }
    }
    return $user;
}

/** Sends visitors who are not logged in (or have the wrong role) away. */
function require_login(?string $role = null): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? null;
        flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
    if ($role !== null && $user['role'] !== $role) {
        http_response_code(403);
        flash('danger', 'You do not have permission to open that page.');
        redirect($user['role'] === 'admin' ? 'admin/dashboard.php' : 'citizen/dashboard.php');
    }
    return $user;
}

function require_super_admin(): array
{
    $user = require_login('admin');
    if ((int) $user['is_super'] !== 1) {
        flash('danger', 'Only the super administrator can manage administrator accounts.');
        redirect('admin/dashboard.php');
    }
    return $user;
}

function login_user(int $userId): void
{
    session_regenerate_id(true); // prevent session fixation
    $_SESSION['user_id'] = $userId;
    $_SESSION['last_activity'] = time();
    unset($_SESSION['csrf']);
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$userId]);
}

function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/** True when this email + IP has failed too many times recently. */
function login_locked(string $email): bool
{
    $count = (int) q_value('SELECT COUNT(*) FROM login_attempts
                            WHERE email = ? AND ip_address = ? AND attempted_at > (NOW() - INTERVAL ? MINUTE)',
        [$email, client_ip(), LOGIN_LOCK_MINUTES]);
    return $count >= LOGIN_MAX_ATTEMPTS;
}

function record_failed_login(string $email): void
{
    q('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)', [$email, client_ip()]);
}

function clear_failed_logins(string $email): void
{
    q('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?', [$email, client_ip()]);
}

/** Home page for the logged-in role. */
function dashboard_path(array $user): string
{
    return $user['role'] === 'admin' ? 'admin/dashboard.php' : 'citizen/dashboard.php';
}
