<?php
/**
 * Authentication and Session Management
 * Apartment Rental Management System (ARMS)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

/**
 * Check if a user is currently logged in
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get current logged in user details
 */
function getCurrentUser(): ?array {
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'user_id' => $_SESSION['user_id'],
        'name'    => $_SESSION['user_name'] ?? 'User',
        'email'   => $_SESSION['user_email'] ?? '',
        'role'    => $_SESSION['user_role'] ?? 'USER'
    ];
}

/**
 * Check if current user has a specific role
 */
function hasRole(string ...$roles): bool {
    if (!isLoggedIn()) {
        return false;
    }
    $currentRole = strtoupper($_SESSION['user_role'] ?? '');
    foreach ($roles as $role) {
        if ($currentRole === strtoupper($role)) {
            return true;
        }
    }
    return false;
}

/**
 * Require login to view a page
 */
function requireLogin(): void {
    if (!isLoggedIn()) {
        $_SESSION['flash_error'] = "Please log in to access this page.";
        header("Location: login.php");
        exit;
    }
}

/**
 * Require specific role(s) to perform an action or view a page
 */
function requireRole(string ...$roles): void {
    requireLogin();
    if (!hasRole(...$roles)) {
        $_SESSION['flash_error'] = "Access denied. Your role (" . ($_SESSION['user_role'] ?? '') . ") does not have permission for this action.";
        header("Location: dashboard.php");
        exit;
    }
}

/**
 * Authenticate user with database credentials
 * Supports both hashed passwords and existing plain-text sample passwords ('123456')
 */
function loginUser(string $email, string $password, string $selectedRole = ''): bool {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT user_id, name, email, password, role, status FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([trim($email)]);
    $user = $stmt->fetch();

    if (!$user) {
        $_SESSION['flash_error'] = "Invalid email or password. Please verify your credentials.";
        return false;
    }

    if ($user['status'] !== 'ACTIVE') {
        $_SESSION['flash_error'] = "Your account is currently inactive. Please contact support.";
        return false;
    }

    $passwordMatches = false;
    if (password_verify($password, $user['password'])) {
        $passwordMatches = true;
    } elseif ($user['password'] === $password) {
        // Matched plain text password from Phase 1-3 seed data!
        $passwordMatches = true;
        // Transparently upgrade to secure bcrypt hash
        try {
            $newHash = password_hash($password, PASSWORD_BCRYPT);
            $upgradeStmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $upgradeStmt->execute([$newHash, $user['user_id']]);
        } catch (Exception $e) {
            // Keep going even if update fails
        }
    }

    if (!$passwordMatches) {
        $_SESSION['flash_error'] = "Invalid email or password. Please verify your credentials.";
        return false;
    }

    $actualRole = strtoupper($user['role'] ?? '');
    if (!in_array($actualRole, ['OWNER', 'USER'])) {
        $_SESSION['flash_error'] = "Account role '$actualRole' is not supported. Only OWNER and USER roles are supported.";
        return false;
    }

    $selectedRole = strtoupper(trim($selectedRole));
    if (empty($selectedRole) || !in_array($selectedRole, ['OWNER', 'USER'])) {
        $_SESSION['flash_error'] = "Please select whether to login as Owner or User.";
        return false;
    }

    // Role-Aware Check: Ensure selected login role matches actual registered role
    if ($actualRole !== $selectedRole) {
        if ($actualRole === 'OWNER') {
            $_SESSION['flash_error'] = "This account is registered as an Owner. Please select Owner to sign in.";
        } else {
            $_SESSION['flash_error'] = "This account is registered as a User. Please select User to sign in.";
        }
        return false;
    }

    // Always store the verified database role in the session
    $_SESSION['user_id']    = (int)$user['user_id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $actualRole;
    return true;
}

/**
 * Destroy session and log out
 */
function logoutUser(): void {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }
    session_destroy();
}
