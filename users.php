<?php
/**
 * User Management Module
 * Demonstrates Unique Constraints, Bcrypt Password Hashing & Role Control
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "User Management";
require_once __DIR__ . '/includes/auth.php';
requireRole('OWNER');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

// Handle User Registration Form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: users.php");
        exit;
    }

    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $role     = strtoupper(trim($_POST['role'] ?? 'USER'));
    $status   = strtoupper(trim($_POST['status'] ?? 'ACTIVE'));

    $errors = [];
    if (empty($name)) $errors[] = "Full name is required.";
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "A valid email address is required.";
    if (empty($password) || strlen($password) < 6) $errors[] = "Password must be at least 6 characters long.";
    if (!in_array($role, ['OWNER', 'USER'])) $errors[] = "Invalid role selected. Only OWNER and USER roles can be registered.";
    if (!in_array($status, ['ACTIVE', 'INACTIVE'])) $errors[] = "Invalid account status.";

    // Prevent duplicate emails (Enforcing UNIQUE constraint at app level before MySQL error)
    $emailStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
    $emailStmt->execute([$email]);
    if ($emailStmt->fetchColumn() > 0) {
        $errors[] = "An account with email '$email' already exists (UNIQUE constraint violation).";
    }

    if (!empty($errors)) {
        setFlash('error', implode(' ', $errors));
    } else {
        try {
            // Hash password securely using standard Bcrypt
            $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

            $stmt = $pdo->prepare("
                INSERT INTO users (name, email, password, phone, role, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$name, $email, $hashedPassword, $phone, $role, $status]);
            setFlash('success', "New user '$name' ($role) registered successfully with hashed credentials!");
        } catch (Exception $e) {
            setFlash('error', "Database error adding user: " . $e->getMessage());
        }
    }
    header("Location: users.php");
    exit;
}

// ------------------------------------------------------------------------------
// FETCH USERS (With Role Filtering)
// ------------------------------------------------------------------------------
$filterRole = strtoupper(trim($_GET['role'] ?? ''));
$sql = "SELECT user_id, name, email, phone, role, status, created_at FROM users WHERE role IN ('OWNER', 'USER')";
$params = [];

if (!empty($filterRole) && in_array($filterRole, ['OWNER', 'USER'])) {
    $sql .= " AND role = ?";
    $params[] = $filterRole;
}
$sql .= " ORDER BY user_id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Row -->
<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <h2 style="font-size: 1.25rem; font-weight: 700;">Registered System Users</h2>
        <p style="font-size: 0.8125rem; color: var(--text-secondary);">
            Manage registered property owners and apartment tenants
        </p>
    </div>
    <div>
        <button class="btn btn-primary" data-modal-target="addUserModal">
            + Register New User
        </button>
    </div>
</div>

<!-- Filters Bar -->
<div class="filter-bar">
    <div class="filter-group">
        <span style="font-size: 0.8125rem; font-weight: 600; color: var(--text-secondary);">Filter by Role:</span>
        <a href="users.php" class="btn btn-sm <?= empty($filterRole) ? 'btn-primary' : 'btn-outline' ?>">All Users</a>
        <a href="users.php?role=OWNER" class="btn btn-sm <?= $filterRole === 'OWNER' ? 'btn-primary' : 'btn-outline' ?>">Owners</a>
        <a href="users.php?role=USER" class="btn btn-sm <?= $filterRole === 'USER' ? 'btn-primary' : 'btn-outline' ?>">Users</a>
    </div>
</div>

<!-- Users Table Card -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">User Accounts List</h3>
        <span class="badge badge-primary"><?= count($users) ?> Registered Users</span>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>Name</th>
                        <th>Email Address</th>
                        <th>Phone</th>
                        <th>System Role</th>
                        <th>Status</th>
                        <th>Member Since</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><strong>#<?= $u['user_id'] ?></strong></td>
                            <td>
                                <strong><?= e($u['name']) ?></strong>
                                <?php if ($currentUser['user_id'] == $u['user_id']): ?>
                                    <span class="badge badge-primary" style="margin-left: 0.375rem;">You</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($u['email']) ?></td>
                            <td><?= e($u['phone'] ?? '-') ?></td>
                            <td>
                                <span class="badge <?= $u['role'] === 'OWNER' ? 'badge-primary' : ($u['role'] === 'USER' ? 'badge-info' : 'badge-secondary') ?>">
                                    <?= e($u['role']) ?>
                                </span>
                            </td>
                            <td><?= getStatusBadge($u['status']) ?></td>
                            <td><?= formatDate($u['created_at'], 'd M Y') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Register New User Modal Form -->
<div class="modal-overlay" id="addUserModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Register New User Account</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="users.php">
            <input type="hidden" name="action" value="add_user">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="new_name">Full Name *</label>
                    <input type="text" id="new_name" name="name" class="form-control" 
                           placeholder="e.g. Priya Sharma" required style="width: 100%;">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="new_email">Email Address *</label>
                        <input type="email" id="new_email" name="email" class="form-control" 
                               placeholder="e.g. priya@gmail.com" required style="width: 100%;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_phone">Phone Number</label>
                        <input type="text" id="new_phone" name="phone" class="form-control" 
                               placeholder="e.g. 9876543219" style="width: 100%;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="new_password">Password * (Min 6 chars)</label>
                        <input type="password" id="new_password" name="password" class="form-control" 
                               placeholder="••••••••" required style="width: 100%;">
                        <div class="form-hint">Must be at least 6 characters long.</div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_role">User Role *</label>
                        <select name="role" id="new_role" class="form-select" style="width: 100%;">
                            <option value="USER">USER (Tenant / Seeker)</option>
                            <option value="OWNER">OWNER (Apartment Owner)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="new_status">Account Status</label>
                    <select name="status" id="new_status" class="form-select" style="width: 100%;">
                        <option value="ACTIVE">ACTIVE</option>
                        <option value="INACTIVE">INACTIVE</option>
                    </select>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Create User</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
