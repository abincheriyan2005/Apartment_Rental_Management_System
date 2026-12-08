<?php
/**
 * Payment & Payment Proof Management Module
 * Demonstrates Separate Verification State, Transactions & Stored Function Integration
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "Token Payments";
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

// Handle Owner Action: Verify Payment Proof
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_payment') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: payments.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Only property owners can verify token payments.");
        header("Location: payments.php");
        exit;
    }

    $paymentId = (int)($_POST['payment_id'] ?? 0);
    $decision  = trim($_POST['decision'] ?? 'VERIFIED'); // VERIFIED or REJECTED

    // Fetch payment and associated booking details
    $stmt = $pdo->prepare("
        SELECT pay.payment_id, pay.booking_id, pay.status AS payment_status, p.owner_id
        FROM payment pay
        INNER JOIN booking b ON pay.booking_id = b.booking_id
        INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id
        INNER JOIN listing l ON e.listing_id = l.listing_id
        INNER JOIN property p ON l.property_id = p.property_id
        WHERE pay.payment_id = ?
    ");
    $stmt->execute([$paymentId]);
    $payInfo = $stmt->fetch();

    if (!$payInfo) {
        setFlash('error', "Payment record not found.");
    } elseif ($payInfo['owner_id'] != $currentUser['user_id']) {
        setFlash('error', "Access denied. You can only verify payments for your own properties.");
    } else {
        // MULTI-TABLE DATABASE TRANSACTION
        try {
            $pdo->beginTransaction();

            if ($decision === 'VERIFIED') {
                // 1. Mark payment verified
                $pdo->prepare("UPDATE payment SET status = 'VERIFIED' WHERE payment_id = ?")->execute([$paymentId]);
                // 2. Mark payment proof verified with timestamp
                $pdo->prepare("UPDATE payment_proof SET verification_status = 'VERIFIED', verified_at = NOW() WHERE payment_id = ?")->execute([$paymentId]);
                // 3. Mark booking CONFIRMED
                $pdo->prepare("UPDATE booking SET status = 'CONFIRMED' WHERE booking_id = ?")->execute([$payInfo['booking_id']]);

                $pdo->commit();
                setFlash('success', "Payment #$paymentId verified! Booking #{$payInfo['booking_id']} is now CONFIRMED.");
            } else {
                // 1. Mark payment rejected
                $pdo->prepare("UPDATE payment SET status = 'REJECTED' WHERE payment_id = ?")->execute([$paymentId]);
                // 2. Mark proof rejected
                $pdo->prepare("UPDATE payment_proof SET verification_status = 'REJECTED', verified_at = NOW() WHERE payment_id = ?")->execute([$paymentId]);
                // 3. Reset booking status to PENDING_PAYMENT
                $pdo->prepare("UPDATE booking SET status = 'PENDING_PAYMENT' WHERE booking_id = ?")->execute([$payInfo['booking_id']]);

                $pdo->commit();
                setFlash('error', "Payment #$paymentId was REJECTED. Booking status reset to PENDING_PAYMENT.");
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('error', "Transaction failed: " . $e->getMessage());
        }
    }
    header("Location: payments.php");
    exit;
}

// ------------------------------------------------------------------------------
// FETCH PAYMENTS (Demonstrating Stored Function GetBookingTotalPayment + JOINs)
// ------------------------------------------------------------------------------
$sql = "
    SELECT 
        pay.payment_id,
        pay.booking_id,
        pay.amount,
        pay.payment_date,
        pay.status AS payment_status,
        pp.proof_id,
        pp.file_path AS proof_file,
        pp.uploaded_at AS proof_uploaded_at,
        pp.verification_status,
        pp.verified_at,
        b.booking_date,
        b.status AS booking_status,
        u_tenant.name AS tenant_name,
        u_tenant.email AS tenant_email,
        p.flat_number,
        p.address,
        u_owner.user_id AS owner_id,
        u_owner.name AS owner_name,
        GetBookingTotalPayment(b.booking_id) AS fn_total_payment
    FROM payment pay
    INNER JOIN booking b ON pay.booking_id = b.booking_id
    INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id
    INNER JOIN users u_tenant ON e.user_id = u_tenant.user_id
    INNER JOIN listing l ON e.listing_id = l.listing_id
    INNER JOIN property p ON l.property_id = p.property_id
    INNER JOIN users u_owner ON p.owner_id = u_owner.user_id
    LEFT JOIN payment_proof pp ON pay.payment_id = pp.payment_id
    WHERE 1=1
";

$params = [];
if (hasRole('USER')) {
    $sql .= " AND e.user_id = ?";
    $params[] = $currentUser['user_id'];
} elseif (hasRole('OWNER')) {
    $sql .= " AND p.owner_id = ?";
    $params[] = $currentUser['user_id'];
}

$sql .= " ORDER BY pay.payment_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Row -->
<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <h2 style="font-size: 1.25rem; font-weight: 700;">Token Payment Transactions</h2>
        <p style="font-size: 0.8125rem; color: var(--text-secondary);">
            Manage token payments and receipt verification
        </p>
    </div>
    <div>
        <a href="bookings.php" class="btn btn-outline btn-sm">&larr; Back to Bookings</a>
    </div>
</div>

<!-- Payments Table Card -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <?= hasRole('USER') ? 'My Payment Records' : 'Payments for My Properties' ?>
        </h3>
        <span class="badge badge-primary"><?= count($payments) ?> Payments</span>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Booking Ref</th>
                        <th>Tenant</th>
                        <th>Flat</th>
                        <th>Amount Paid</th>
                        <th>Payment Date</th>
                        <th>Proof Receipt</th>
                        <th>Verification Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="9" class="empty-state">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                                    <line x1="1" y1="10" x2="23" y2="10"></line>
                                </svg>
                                <p>No payment records found in the database.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payments as $pay): ?>
                            <tr>
                                <td><strong>#PAY-<?= $pay['payment_id'] ?></strong></td>
                                <td>
                                    <a href="bookings.php"><strong>#BK-<?= $pay['booking_id'] ?></strong></a>
                                </td>
                                <td>
                                    <strong><?= e($pay['tenant_name']) ?></strong><br>
                                    <small class="text-muted"><?= e($pay['tenant_email']) ?></small>
                                </td>
                                <td><strong>Flat <?= e($pay['flat_number']) ?></strong></td>
                                <td>
                                    <strong style="color: var(--primary);"><?= formatCurrency($pay['amount']) ?></strong><br>
                                    <small class="text-muted" title="Calculated via MySQL Stored Function GetBookingTotalPayment()">
                                        fn_sum: <?= formatCurrency($pay['fn_total_payment']) ?>
                                    </small>
                                </td>
                                <td><?= formatDate($pay['payment_date'], 'd M Y, h:i A') ?></td>
                                <td>
                                    <?php if (!empty($pay['proof_file'])): ?>
                                        <a href="<?= e($pay['proof_file']) ?>" target="_blank" class="btn btn-sm btn-outline" style="font-size: 0.75rem;">
                                            📄 View Proof
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">No File</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= getStatusBadge($pay['verification_status'] ?? $pay['payment_status']) ?></td>
                                <td>
                                    <?php if (($pay['verification_status'] ?? '') === 'PENDING' && hasRole('OWNER') && $pay['owner_id'] == $currentUser['user_id']): ?>
                                        <div style="display: flex; gap: 0.375rem;">
                                            <form method="POST" action="payments.php" style="display: inline;">
                                                <input type="hidden" name="action" value="verify_payment">
                                                <input type="hidden" name="decision" value="VERIFIED">
                                                <input type="hidden" name="payment_id" value="<?= $pay['payment_id'] ?>">
                                                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                                <button type="submit" class="btn btn-sm btn-success" data-confirm="Verify this payment and CONFIRM the booking?">
                                                    ✓ Approve
                                                </button>
                                            </form>
                                            <form method="POST" action="payments.php" style="display: inline;">
                                                <input type="hidden" name="action" value="verify_payment">
                                                <input type="hidden" name="decision" value="REJECTED">
                                                <input type="hidden" name="payment_id" value="<?= $pay['payment_id'] ?>">
                                                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" data-confirm="Reject this payment proof?">
                                                    ✕ Reject
                                                </button>
                                            </form>
                                        </div>
                                    <?php elseif (($pay['verification_status'] ?? '') === 'VERIFIED'): ?>
                                        <span class="badge badge-success">✓ Confirmed</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary"><?= e($pay['payment_status']) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
