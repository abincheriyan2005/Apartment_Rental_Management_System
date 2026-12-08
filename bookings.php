<?php
/**
 * Booking Management Module
 * Demonstrates Transactions, Referential Constraints, and Token Payment Workflow
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "Rental Bookings";
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

// Handle Tenant Action: Submit Token Payment with Payment Proof
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_payment') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: bookings.php");
        exit;
    }

    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $amount    = (float)($_POST['amount'] ?? 0);

    // Fetch booking details
    $bStmt = $pdo->prepare("
        SELECT b.booking_id, b.status AS booking_status, e.user_id, l.token_amount, l.listing_id
        FROM booking b
        INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id
        INNER JOIN listing l ON e.listing_id = l.listing_id
        WHERE b.booking_id = ?
    ");
    $bStmt->execute([$bookingId]);
    $booking = $bStmt->fetch();

    if (!$booking) {
        setFlash('error', "Booking record not found.");
    } elseif ($booking['booking_status'] !== 'PENDING_PAYMENT') {
        setFlash('error', "This booking is not currently awaiting payment (Current status: " . $booking['booking_status'] . ").");
    } elseif (hasRole('USER') && $booking['user_id'] != $currentUser['user_id']) {
        setFlash('error', "Access denied. You can only submit payments for your own bookings.");
    } elseif ($amount <= 0) {
        setFlash('error', "Payment amount must be greater than zero.");
    } else {
        // Handle file upload for proof_file
        $proofPath = 'uploads/sample_receipt.png'; // default fallback
        if (!empty($_FILES['proof_file']['name']) && $_FILES['proof_file']['error'] === UPLOAD_ERR_OK) {
            $fileTmp  = $_FILES['proof_file']['tmp_name'];
            $fileName = 'proof_' . time() . '_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '', $_FILES['proof_file']['name']);
            $destDir  = __DIR__ . '/uploads/';
            if (!is_dir($destDir)) {
                mkdir($destDir, 0777, true);
            }
            if (move_uploaded_file($fileTmp, $destDir . $fileName)) {
                $proofPath = 'uploads/' . $fileName;
            }
        }

        // TRANSACTION: Insert Payment -> Insert Payment Proof -> Update Booking Status
        try {
            $pdo->beginTransaction();

            // 1. Insert payment record (Enforces 1:1 unique booking_id)
            $pStmt = $pdo->prepare("
                INSERT INTO payment (booking_id, amount, payment_date, status)
                VALUES (?, ?, NOW(), 'PENDING')
            ");
            $pStmt->execute([$bookingId, $amount]);
            $paymentId = $pdo->lastInsertId();

            // 2. Insert payment_proof record (Enforces 1:1 unique payment_id)
            $ppStmt = $pdo->prepare("
                INSERT INTO payment_proof (payment_id, file_path, uploaded_at, verification_status)
                VALUES (?, ?, NOW(), 'PENDING')
            ");
            $ppStmt->execute([$paymentId, $proofPath]);

            // 3. Update booking status to PAYMENT_SUBMITTED
            $ubStmt = $pdo->prepare("UPDATE booking SET status = 'PAYMENT_SUBMITTED' WHERE booking_id = ?");
            $ubStmt->execute([$bookingId]);

            $pdo->commit();
            setFlash('success', "Token payment of " . formatCurrency($amount) . " submitted! Awaiting owner verification.");
            header("Location: payments.php");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('error', "Transaction failed: " . $e->getMessage());
        }
    }
    header("Location: bookings.php");
    exit;
}

// Handle Cancel Booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_booking') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: bookings.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Access denied. Only property owners can cancel bookings.");
        header("Location: bookings.php");
        exit;
    }

    $bookingId = (int)($_POST['booking_id'] ?? 0);

    // Fetch listing ID and verify owner
    $bStmt = $pdo->prepare("
        SELECT b.booking_id, b.status, l.listing_id, p.owner_id
        FROM booking b
        INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id
        INNER JOIN listing l ON e.listing_id = l.listing_id
        INNER JOIN property p ON l.property_id = p.property_id
        WHERE b.booking_id = ?
    ");
    $bStmt->execute([$bookingId]);
    $bInfo = $bStmt->fetch();

    if (!$bInfo || $bInfo['owner_id'] != $currentUser['user_id']) {
        setFlash('error', "Access denied. You can only cancel bookings for your own properties.");
        header("Location: bookings.php");
        exit;
    }

    try {
        $pdo->beginTransaction();
        // Cancel booking
        $pdo->prepare("UPDATE booking SET status = 'CANCELLED' WHERE booking_id = ?")->execute([$bookingId]);
        // Release listing back to AVAILABLE
        $pdo->prepare("UPDATE listing SET status = 'AVAILABLE' WHERE listing_id = ?")->execute([$bInfo['listing_id']]);
        $pdo->commit();
        setFlash('success', "Booking #$bookingId cancelled and apartment listing released back to AVAILABLE.");
    } catch (Exception $e) {
        $pdo->rollBack();
        setFlash('error', "Transaction failed: " . $e->getMessage());
    }
    header("Location: bookings.php");
    exit;
}

// ------------------------------------------------------------------------------
// FETCH BOOKINGS (Multi-Table JOINs)
// ------------------------------------------------------------------------------
$sql = "
    SELECT 
        b.booking_id,
        b.booking_date,
        b.status AS booking_status,
        e.enquiry_id,
        e.message AS enquiry_message,
        u_tenant.user_id AS tenant_id,
        u_tenant.name AS tenant_name,
        u_tenant.email AS tenant_email,
        u_tenant.phone AS tenant_phone,
        l.listing_id,
        l.rent_amount,
        l.token_amount,
        p.flat_number,
        p.address,
        u_owner.user_id AS owner_id,
        u_owner.name AS owner_name,
        pay.payment_id,
        pay.amount AS paid_amount,
        pay.status AS payment_status,
        pp.verification_status
    FROM booking b
    INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id
    INNER JOIN users u_tenant ON e.user_id = u_tenant.user_id
    INNER JOIN listing l ON e.listing_id = l.listing_id
    INNER JOIN property p ON l.property_id = p.property_id
    INNER JOIN users u_owner ON p.owner_id = u_owner.user_id
    LEFT JOIN payment pay ON b.booking_id = pay.booking_id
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

$sql .= " ORDER BY b.booking_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Row -->
<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <h2 style="font-size: 1.25rem; font-weight: 700;">Rental Bookings</h2>
        <p style="font-size: 0.8125rem; color: var(--text-secondary);">
            Manage and monitor apartment reservation bookings
        </p>
    </div>
    <div>
        <a href="payments.php" class="btn btn-outline btn-sm">View Token Payments &rarr;</a>
    </div>
</div>

<!-- Bookings Table Card -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <?= hasRole('USER') ? 'My Bookings' : 'Bookings for My Properties' ?>
        </h3>
        <span class="badge badge-primary"><?= count($bookings) ?> Total Bookings</span>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Tenant</th>
                        <th>Flat & Property</th>
                        <th>Token Required</th>
                        <th>Date</th>
                        <th>Booking Status</th>
                        <th>Payment Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($bookings)): ?>
                        <tr>
                            <td colspan="8" class="empty-state">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="16" y1="2" x2="16" y2="6"></line>
                                    <line x1="8" y1="2" x2="8" y2="6"></line>
                                </svg>
                                <p>No booking records found in the database.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($bookings as $bk): ?>
                            <tr>
                                <td><strong>#BK-<?= $bk['booking_id'] ?></strong></td>
                                <td>
                                    <strong><?= e($bk['tenant_name']) ?></strong><br>
                                    <small class="text-muted"><?= e($bk['tenant_email']) ?></small>
                                </td>
                                <td>
                                    <strong>Flat <?= e($bk['flat_number']) ?></strong><br>
                                    <small class="text-muted">Owner: <?= e($bk['owner_name']) ?></small>
                                </td>
                                <td><strong style="color: var(--primary);"><?= formatCurrency($bk['token_amount']) ?></strong></td>
                                <td><?= formatDate($bk['booking_date'], 'd M Y') ?></td>
                                <td><?= getStatusBadge($bk['booking_status']) ?></td>
                                <td>
                                    <?php if (!empty($bk['payment_status'])): ?>
                                        <?= getStatusBadge($bk['payment_status']) ?>
                                    <?php else: ?>
                                        <span class="status-badge badge-secondary">UNPAID</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($bk['booking_status'] === 'PENDING_PAYMENT'): ?>
                                        <?php if (hasRole('USER') && $bk['tenant_id'] == $currentUser['user_id']): ?>
                                            <button class="btn btn-sm btn-success" 
                                                    onclick="openPaymentModal(<?= $bk['booking_id'] ?>, <?= $bk['token_amount'] ?>, 'Flat <?= e($bk['flat_number']) ?>')">
                                                Pay Token Deposit &rarr;
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted" style="font-size: 0.8125rem;">Awaiting Tenant Payment</span>
                                        <?php endif; ?>
                                    <?php elseif ($bk['booking_status'] === 'PAYMENT_SUBMITTED'): ?>
                                        <a href="payments.php" class="btn btn-sm btn-outline">
                                            Verify Payment &rarr;
                                        </a>
                                    <?php elseif ($bk['booking_status'] === 'CONFIRMED'): ?>
                                        <span class="badge badge-success">✓ Confirmed</span>
                                    <?php endif; ?>

                                    <?php if ($bk['booking_status'] !== 'CANCELLED' && $bk['booking_status'] !== 'CONFIRMED' && hasRole('OWNER') && $bk['owner_id'] == $currentUser['user_id']): ?>
                                        <form method="POST" action="bookings.php" style="display: inline; margin-left: 0.25rem;">
                                            <input type="hidden" name="action" value="cancel_booking">
                                            <input type="hidden" name="booking_id" value="<?= $bk['booking_id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" style="color: var(--danger); border-color: var(--danger-light);"
                                                    data-confirm="Cancel this booking and release the flat back to AVAILABLE?">
                                                Cancel
                                            </button>
                                        </form>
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

<!-- Token Payment Modal (Tenant Submission) -->
<div class="modal-overlay" id="paymentModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title" id="paymentModalTitle">Submit Token Payment</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="bookings.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="submit_payment">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <input type="hidden" name="booking_id" id="paymentBookingId" value="">

            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="paymentAmount">Token Amount (₹) *</label>
                    <input type="number" id="paymentAmount" name="amount" class="form-control" 
                           step="0.01" required readonly style="width: 100%; background: #f8fafc; font-weight: 700;">
                    <div class="form-hint">Fixed token payment amount defined by the apartment listing.</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="proof_file">Upload Payment Receipt / UPI Screenshot</label>
                    <input type="file" id="proof_file" name="proof_file" class="form-control" accept="image/*,.pdf" style="width: 100%;">
                    <div class="form-hint">
                        Accepted formats: JPG, PNG, or PDF receipt.
                    </div>
                </div>

                <div class="alert alert-info" style="margin-bottom: 0;">
                    <span class="alert-icon">ℹ</span>
                    <span class="alert-text">
                        <strong>Note:</strong> Submitting payment records a pending payment. Your booking will be marked <strong>CONFIRMED</strong> once verified by the apartment owner.
                    </span>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Token Payment</button>
            </div>
        </form>
    </div>
</div>

<script>
function openPaymentModal(bookingId, amount, flatTitle) {
    document.getElementById('paymentBookingId').value = bookingId;
    document.getElementById('paymentAmount').value = amount;
    document.getElementById('paymentModalTitle').innerText = 'Submit Token Payment for ' + flatTitle;
    document.getElementById('paymentModal').classList.add('active');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
