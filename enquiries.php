<?php
/**
 * Enquiry Management Module
 * Demonstrates Multi-Table Joins & Transaction-backed Enquiry Acceptance
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "Rental Enquiries";
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

// Handle Owner Action: Accept Enquiry (Initiates Booking via Database Transaction)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'accept_enquiry') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: enquiries.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Only property owners can accept enquiries.");
        header("Location: enquiries.php");
        exit;
    }

    $enquiryId = (int)($_POST['enquiry_id'] ?? 0);

    // Fetch enquiry and verify owner
    $enqStmt = $pdo->prepare("
        SELECT e.enquiry_id, e.status, e.listing_id, p.property_id, p.owner_id, p.flat_number
        FROM enquiry e
        INNER JOIN listing l ON e.listing_id = l.listing_id
        INNER JOIN property p ON l.property_id = p.property_id
        WHERE e.enquiry_id = ?
    ");
    $enqStmt->execute([$enquiryId]);
    $enq = $enqStmt->fetch();

    if (!$enq) {
        setFlash('error', "Enquiry not found.");
    } elseif ($enq['status'] !== 'PENDING') {
        setFlash('error', "This enquiry has already been " . strtolower($enq['status']) . ".");
    } elseif ($enq['owner_id'] != $currentUser['user_id']) {
        setFlash('error', "Access denied. You can only manage enquiries for your own properties.");
    } else {
        // EXECUTE TRANSACTION: Accept Enquiry -> Create Booking -> Update Listing to RESERVED
        try {
            $pdo->beginTransaction();

            // 1. Update enquiry status to ACCEPTED
            $uEnq = $pdo->prepare("UPDATE enquiry SET status = 'ACCEPTED' WHERE enquiry_id = ?");
            $uEnq->execute([$enquiryId]);

            // 2. Create corresponding booking record (Enforces 1:1 relationship)
            $iBook = $pdo->prepare("INSERT INTO booking (enquiry_id, status) VALUES (?, 'PENDING_PAYMENT')");
            $iBook->execute([$enquiryId]);
            $newBookingId = $pdo->lastInsertId();

            // 3. Mark listing status as RESERVED
            $uList = $pdo->prepare("UPDATE listing SET status = 'RESERVED' WHERE listing_id = ?");
            $uList->execute([$enq['listing_id']]);

            // Commit atomic transaction
            $pdo->commit();
            setFlash('success', "Enquiry accepted! Booking #$newBookingId has been created with status PENDING_PAYMENT, and Flat " . $enq['flat_number'] . " is now RESERVED.");
            header("Location: bookings.php");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('error', "Transaction failed and was rolled back: " . $e->getMessage());
        }
    }
    header("Location: enquiries.php");
    exit;
}

// Handle Reject Enquiry
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reject_enquiry') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: enquiries.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Only property owners can reject enquiries.");
        header("Location: enquiries.php");
        exit;
    }

    $enquiryId = (int)($_POST['enquiry_id'] ?? 0);

    // Verify ownership before rejecting
    $enqStmt = $pdo->prepare("
        SELECT e.enquiry_id, p.owner_id
        FROM enquiry e
        INNER JOIN listing l ON e.listing_id = l.listing_id
        INNER JOIN property p ON l.property_id = p.property_id
        WHERE e.enquiry_id = ?
    ");
    $enqStmt->execute([$enquiryId]);
    $enq = $enqStmt->fetch();

    if (!$enq || $enq['owner_id'] != $currentUser['user_id']) {
        setFlash('error', "Access denied. You can only manage enquiries for your own properties.");
        header("Location: enquiries.php");
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE enquiry SET status = 'REJECTED' WHERE enquiry_id = ?");
        $stmt->execute([$enquiryId]);
        setFlash('success', "Enquiry #$enquiryId has been marked as REJECTED.");
    } catch (Exception $e) {
        setFlash('error', "Database error: " . $e->getMessage());
    }
    header("Location: enquiries.php");
    exit;
}

// ------------------------------------------------------------------------------
// FETCH ENQUIRIES (Demonstrating Multi-Table JOINs)
// ------------------------------------------------------------------------------
$sql = "
    SELECT 
        e.enquiry_id,
        e.user_id AS tenant_id,
        e.message,
        e.enquiry_date,
        e.status AS enquiry_status,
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
        b.booking_id,
        b.status AS booking_status
    FROM enquiry e
    INNER JOIN users u_tenant ON e.user_id = u_tenant.user_id
    INNER JOIN listing l ON e.listing_id = l.listing_id
    INNER JOIN property p ON l.property_id = p.property_id
    INNER JOIN users u_owner ON p.owner_id = u_owner.user_id
    LEFT JOIN booking b ON e.enquiry_id = b.enquiry_id
    WHERE 1=1
";

$params = [];
// Role filtering: Tenants see their own enquiries; Owners see enquiries for their properties
if (hasRole('USER')) {
    $sql .= " AND e.user_id = ?";
    $params[] = $currentUser['user_id'];
} elseif (hasRole('OWNER')) {
    $sql .= " AND p.owner_id = ?";
    $params[] = $currentUser['user_id'];
}

$sql .= " ORDER BY e.enquiry_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$enquiries = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Row -->
<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <h2 style="font-size: 1.25rem; font-weight: 700;">Rental Enquiries</h2>
        <p style="font-size: 0.8125rem; color: var(--text-secondary);">
            Track and respond to tenant rental enquiries
        </p>
    </div>
    <div>
        <a href="listings.php" class="btn btn-outline btn-sm">Browse Listings to Send Enquiry &rarr;</a>
    </div>
</div>

<!-- Enquiries Table Card -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <?= hasRole('USER') ? 'My Sent Enquiries' : 'Received Enquiries for My Properties' ?>
        </h3>
        <span class="badge badge-primary"><?= count($enquiries) ?> Total Enquiries</span>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tenant</th>
                        <th>Apartment Flat</th>
                        <th>Message</th>
                        <th>Date</th>
                        <th>Enquiry Status</th>
                        <th>Actions / Workflow</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($enquiries)): ?>
                        <tr>
                            <td colspan="7" class="empty-state">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                                </svg>
                                <p>No enquiry records found for your account.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($enquiries as $enq): ?>
                            <tr>
                                <td><strong>#<?= $enq['enquiry_id'] ?></strong></td>
                                <td>
                                    <strong><?= e($enq['tenant_name']) ?></strong><br>
                                    <small class="text-muted"><?= e($enq['tenant_email']) ?> &bull; <?= e($enq['tenant_phone'] ?? 'No Phone') ?></small>
                                </td>
                                <td>
                                    <strong>Flat <?= e($enq['flat_number']) ?></strong><br>
                                    <small class="text-muted">Rent: <?= formatCurrency($enq['rent_amount']) ?> &bull; Token: <?= formatCurrency($enq['token_amount']) ?></small>
                                </td>
                                <td style="max-width: 250px;">
                                    <?= e($enq['message']) ?>
                                </td>
                                <td><?= formatDate($enq['enquiry_date'], 'd M Y, h:i A') ?></td>
                                <td><?= getStatusBadge($enq['enquiry_status']) ?></td>
                                <td>
                                    <?php if ($enq['enquiry_status'] === 'PENDING'): ?>
                                        <?php if (hasRole('OWNER')): ?>
                                            <div style="display: flex; gap: 0.375rem;">
                                                <form method="POST" action="enquiries.php" style="display: inline;">
                                                    <input type="hidden" name="action" value="accept_enquiry">
                                                    <input type="hidden" name="enquiry_id" value="<?= $enq['enquiry_id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                                    <button type="submit" class="btn btn-sm btn-success" data-confirm="Accept this enquiry and create a booking record?">
                                                        Accept & Book
                                                    </button>
                                                </form>
                                                <form method="POST" action="enquiries.php" style="display: inline;">
                                                    <input type="hidden" name="action" value="reject_enquiry">
                                                    <input type="hidden" name="enquiry_id" value="<?= $enq['enquiry_id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="Reject this enquiry?">
                                                        Reject
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted" style="font-size: 0.8125rem;">Awaiting Owner Review</span>
                                        <?php endif; ?>
                                    <?php elseif ($enq['enquiry_status'] === 'ACCEPTED'): ?>
                                        <?php if (!empty($enq['booking_id'])): ?>
                                            <a href="bookings.php" class="btn btn-sm btn-outline">
                                                View Booking #<?= $enq['booking_id'] ?> &rarr;
                                            </a>
                                        <?php else: ?>
                                            <span class="badge badge-success">Accepted</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Rejected</span>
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
