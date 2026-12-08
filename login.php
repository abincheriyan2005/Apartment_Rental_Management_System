<?php
/**
 * Login Page with Role-Aware Authentication
 * Apartment Rental Management System (ARMS)
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit;
}

$pdo = getDBConnection();
$error = '';
$success = '';

// Check if any flash message was set in session
if (!empty($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

if (!empty($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

$selectedRole = strtoupper(trim($_POST['login_role'] ?? 'USER'));

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email        = trim($_POST['email'] ?? '');
    $password     = trim($_POST['password'] ?? '');
    $selectedRole = strtoupper(trim($_POST['login_role'] ?? ''));

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = "Security validation failed. Please try again.";
    } elseif (empty($email) || empty($password)) {
        $error = "Please enter both email and password.";
    } elseif (empty($selectedRole) || !in_array($selectedRole, ['OWNER', 'USER'])) {
        $error = "Please select whether to sign in as Owner or User.";
    } else {
        if (loginUser($email, $password, $selectedRole)) {
            setFlash('success', "Welcome back, " . $_SESSION['user_name'] . "!");
            header("Location: dashboard.php");
            exit;
        } else {
            $error = $_SESSION['flash_error'] ?? "Invalid email or password. Please verify your credentials.";
            unset($_SESSION['flash_error']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | Apartment Rental Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .login-card {
            background: #ffffff;
            border-radius: var(--radius-lg);
            width: 100%;
            max-width: 440px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35);
            overflow: hidden;
        }
        .login-header {
            background: #0284c7;
            padding: 2rem 1.75rem 1.75rem;
            color: #ffffff;
            text-align: center;
        }
        .login-logo {
            width: 52px;
            height: 52px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 0.75rem;
        }
        .login-header h1 {
            font-size: 1.35rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }
        .login-header p {
            font-size: 0.8125rem;
            opacity: 0.9;
        }
        .login-body {
            padding: 2rem 1.75rem 2.25rem;
        }
        /* Role Selection Cards */
        .role-selector-label {
            font-size: 0.8125rem;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
            display: block;
        }
        .role-selector-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }
        .role-option-card {
            position: relative;
            cursor: pointer;
            margin: 0;
            display: block;
        }
        .role-option-card input[type="radio"] {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }
        .role-card-content {
            border: 1.5px solid var(--border-color);
            background: #f8fafc;
            border-radius: var(--radius-md);
            padding: 0.75rem 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--text-secondary);
            transition: all 0.2s ease;
            user-select: none;
        }
        .role-card-content svg {
            color: var(--text-muted);
            transition: color 0.2s ease;
        }
        .role-option-card:hover .role-card-content {
            background: #f1f5f9;
            border-color: #94a3b8;
            color: var(--text-primary);
        }
        .role-option-card input[type="radio"]:checked + .role-card-content {
            background: #f0f9ff;
            border-color: #0284c7;
            color: #0284c7;
            font-weight: 700;
            box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.2);
        }
        .role-option-card input[type="radio"]:checked + .role-card-content svg {
            color: #0284c7;
        }
        .auth-switch-link {
            text-align: center;
            margin-top: 1.5rem;
            font-size: 0.875rem;
            color: var(--text-secondary);
        }
        .auth-switch-link a {
            color: #0284c7;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
        }
        .auth-switch-link a:hover {
            color: #0369a1;
            text-decoration: underline;
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <div class="login-logo">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                <polyline points="9 22 9 12 15 12 15 22"></polyline>
            </svg>
        </div>
        <h1>Apartment Rental Management</h1>
        <p>Find your next home</p>
    </div>

    <div class="login-body">
        <?php if (!empty($success)): ?>
            <div class="alert alert-success">
                <span class="alert-icon">✓</span>
                <span class="alert-text"><?= e($success) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <span class="alert-icon">⚠</span>
                <span class="alert-text"><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <!-- Login As Role Selector -->
            <div class="form-group">
                <label class="role-selector-label">Login As</label>
                <div class="role-selector-grid">
                    <label class="role-option-card" for="role_owner">
                        <input type="radio" id="role_owner" name="login_role" value="OWNER" 
                               <?= $selectedRole === 'OWNER' ? 'checked' : '' ?> required>
                        <div class="role-card-content">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                                <polyline points="9 22 9 12 15 12 15 22"></polyline>
                            </svg>
                            <span>Owner</span>
                        </div>
                    </label>

                    <label class="role-option-card" for="role_user">
                        <input type="radio" id="role_user" name="login_role" value="USER" 
                               <?= $selectedRole === 'USER' ? 'checked' : '' ?> required>
                        <div class="role-card-content">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>User</span>
                        </div>
                    </label>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-control" style="width: 100%;" 
                       placeholder="e.g. arun@gmail.com" required value="<?= e($_POST['email'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control" style="width: 100%;" 
                       placeholder="••••••••" required>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 0.5rem;">
                Sign In
            </button>
        </form>

        <div class="auth-switch-link">
            New to ARMS? <a href="register.php">Create an account</a>
        </div>
    </div>
</div>

</body>
</html>
