<?php
/**
 * User Registration Page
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

$name     = trim($_POST['name'] ?? '');
$email    = trim($_POST['email'] ?? '');
$phone    = trim($_POST['phone'] ?? '');
$role     = strtoupper(trim($_POST['role'] ?? 'USER'));

// Handle Registration Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password        = trim($_POST['password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = "Security validation failed. Please try again.";
    } elseif (empty($name) || empty($email) || empty($password) || empty($confirmPassword) || empty($role)) {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!in_array($role, ['OWNER', 'USER'])) {
        $error = "Please select a valid role (Owner or User).";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match. Please verify your password confirmation.";
    } else {
        // Enforce UNIQUE email constraint before database insertion
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $error = "An account with email '$email' already exists. Please sign in or use another email.";
        } else {
            try {
                // Securely hash the password using Bcrypt
                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

                $insertStmt = $pdo->prepare("
                    INSERT INTO users (name, email, password, phone, role, status, created_at)
                    VALUES (?, ?, ?, ?, ?, 'ACTIVE', NOW())
                ");
                $insertStmt->execute([$name, $email, $hashedPassword, $phone, $role]);

                // Redirect to login page with clear success message
                $_SESSION['flash_success'] = "Account created successfully for $name ($role)! Please sign in below.";
                header("Location: login.php");
                exit;
            } catch (Exception $e) {
                $error = "Database error while creating your account: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | Apartment Rental Management System (ARMS)</title>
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
            padding: 2rem 1.5rem;
        }
        .register-card {
            background: #ffffff;
            border-radius: var(--radius-lg);
            width: 100%;
            max-width: 480px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35);
            overflow: hidden;
        }
        .register-header {
            background: #0284c7;
            padding: 2rem 1.75rem 1.75rem;
            color: #ffffff;
            text-align: center;
        }
        .register-logo {
            width: 52px;
            height: 52px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 0.75rem;
        }
        .register-header h1 {
            font-size: 1.35rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }
        .register-header p {
            font-size: 0.8125rem;
            opacity: 0.9;
        }
        .register-body {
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

<div class="register-card">
    <div class="register-header">
        <div class="register-logo">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2">
                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="8.5" cy="7" r="4"></circle>
                <line x1="20" y1="8" x2="20" y2="14"></line>
                <line x1="23" y1="11" x2="17" y2="11"></line>
            </svg>
        </div>
        <h1>Create an Account</h1>
        <p>Apartment Rental Management System (ARMS)</p>
    </div>

    <div class="register-body">
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <span class="alert-icon">⚠</span>
                <span class="alert-text"><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <!-- Register As Role Selection -->
            <div class="form-group">
                <label class="role-selector-label">Register As *</label>
                <div class="role-selector-grid">
                    <label class="role-option-card" for="reg_role_owner">
                        <input type="radio" id="reg_role_owner" name="role" value="OWNER" 
                               <?= $role === 'OWNER' ? 'checked' : '' ?> required>
                        <div class="role-card-content">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                                <polyline points="9 22 9 12 15 12 15 22"></polyline>
                            </svg>
                            <span>Owner</span>
                        </div>
                    </label>

                    <label class="role-option-card" for="reg_role_user">
                        <input type="radio" id="reg_role_user" name="role" value="USER" 
                               <?= $role === 'USER' ? 'checked' : '' ?> required>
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

            <!-- Full Name -->
            <div class="form-group">
                <label class="form-label" for="name">Full Name *</label>
                <input type="text" id="name" name="name" class="form-control" style="width: 100%;" 
                       placeholder="e.g. Priya Sharma" required value="<?= e($name) ?>">
            </div>

            <!-- Email & Phone in responsive row -->
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="email">Email Address *</label>
                    <input type="email" id="email" name="email" class="form-control" style="width: 100%;" 
                           placeholder="e.g. priya@gmail.com" required value="<?= e($email) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" class="form-control" style="width: 100%;" 
                           placeholder="e.g. 9876543210" value="<?= e($phone) ?>">
                </div>
            </div>

            <!-- Password & Confirm Password -->
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="password">Password * (Min 6 chars)</label>
                    <input type="password" id="password" name="password" class="form-control" style="width: 100%;" 
                           placeholder="••••••••" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" style="width: 100%;" 
                           placeholder="••••••••" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 0.75rem;">
                Create Account
            </button>
        </form>

        <div class="auth-switch-link">
            Already have an account? <a href="login.php">Sign In</a>
        </div>
    </div>
</div>

</body>
</html>
