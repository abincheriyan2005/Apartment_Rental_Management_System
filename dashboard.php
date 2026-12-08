<?php
/**
 * Dashboard Module - Summary Metrics & Recent Activity
 * Demonstrates SQL COUNT, SUM, GROUP BY, and INNER JOINs
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "System Dashboard";
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

// ------------------------------------------------------------------------------
// 1. STATISTICAL AGGREGATIONS USING SQL (COUNT, SUM, GROUP BY)
// ------------------------------------------------------------------------------

// Total Properties
$totalProperties = (int)$pdo->query("SELECT COUNT(*) FROM property")->fetchColumn();

// Total Listings & Available Listings
$totalListings = (int)$pdo->query("SELECT COUNT(*) FROM listing")->fetchColumn();
$availableListings = (int)$pdo->query("SELECT COUNT(*) FROM listing WHERE status = 'AVAILABLE'")->fetchColumn();

// Total Registered Users
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

// Users count by Role (Demonstrating SQL GROUP BY)
$usersByRoleStmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
$usersByRole = $usersByRoleStmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Total Bookings
$totalBookings = (int)$pdo->query("SELECT COUNT(*) FROM booking")->fetchColumn();

// Total Payments (Demonstrating SQL SUM & COALESCE)
$totalPaymentAmount = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payment")->fetchColumn();
$verifiedPaymentAmount = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payment WHERE status = 'VERIFIED'")->fetchColumn();

// Total Enquiries
$totalEnquiries = (int)$pdo->query("SELECT COUNT(*) FROM enquiry")->fetchColumn();
$pendingEnquiries = (int)$pdo->query("SELECT COUNT(*) FROM enquiry WHERE status = 'PENDING'")->fetchColumn();

// ------------------------------------------------------------------------------
// 2. RECENT ACTIVITY QUERIES (Demonstrating INNER JOIN across 3 tables)
// ------------------------------------------------------------------------------

// Recent Listings
$recentListingsStmt = $pdo->query("
    SELECT 
        l.listing_id,
        l.rent_amount,
        l.token_amount,
        l.listing_date,
        l.available_from,
        l.status AS listing_status,
        p.flat_number,
        p.address,
        p.bedrooms,
        p.flat_type,
        u.name AS owner_name
    FROM listing l
    INNER JOIN property p ON l.property_id = p.property_id
    INNER JOIN users u ON p.owner_id = u.user_id
    ORDER BY l.listing_id DESC
    LIMIT 4
");
$recentListings = $recentListingsStmt->fetchAll();


// Recent Bookings
$recentBookingsStmt = $pdo->query("
    SELECT 
        b.booking_id,
        b.booking_date,
        b.status AS booking_status,
        u.name AS tenant_name,
        p.flat_number,
        l.token_amount
    FROM booking b
    INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id
    INNER JOIN users u ON e.user_id = u.user_id
    INNER JOIN listing l ON e.listing_id = l.listing_id
    INNER JOIN property p ON l.property_id = p.property_id
    ORDER BY b.booking_id DESC
    LIMIT 5
");
$recentBookings = $recentBookingsStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Welcome Banner -->
<div class="card" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); color: #ffffff; border: none; margin-bottom: 1.5rem;">
    <div class="card-body" style="padding: 1.5rem 1.75rem;">
        <h2 style="font-size: 1.35rem; font-weight: 700; margin-bottom: 0.25rem;">
            Welcome, <?= e($currentUser['name']) ?> (<?= e($currentUser['role']) ?>)
        </h2>
        <p style="font-size: 0.875rem; opacity: 0.9;">
            Manage your properties, listings, and rental bookings with ease.
        </p>
    </div>
</div>

<!-- Key Performance Stats Grid (Live SQL Aggregations) -->
<div class="stats-grid">
    <!-- Properties -->
    <div class="stat-card">
        <div class="stat-icon blue">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                <polyline points="9 22 9 12 15 12 15 22"></polyline>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= $totalProperties ?></span>
            <span class="stat-label">Properties Registered</span>
            <span class="stat-sub">Total registered properties</span>
        </div>
    </div>

    <!-- Active Listings -->
    <div class="stat-card">
        <div class="stat-icon green">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= $availableListings ?> / <?= $totalListings ?></span>
            <span class="stat-label">Available Listings</span>
            <span class="stat-sub">Ready for immediate move-in</span>
        </div>
    </div>

    <!-- Enquiries -->
    <div class="stat-card">
        <div class="stat-icon amber">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= $pendingEnquiries ?></span>
            <span class="stat-label">Pending Enquiries</span>
            <span class="stat-sub"><?= $totalEnquiries ?> total enquiries received</span>
        </div>
    </div>

    <!-- Bookings & Revenue -->
    <div class="stat-card">
        <div class="stat-icon indigo">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                <line x1="1" y1="10" x2="23" y2="10"></line>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= $totalBookings ?></span>
            <span class="stat-label">Bookings Handled</span>
            <span class="stat-sub"><?= formatCurrency($verifiedPaymentAmount) ?> verified payments</span>
        </div>
    </div>
</div>

<!-- Recent Rental Listings Card -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Recent Rental Listings</h3>
        <a href="listings.php" class="btn btn-sm btn-outline">View All Listings &rarr;</a>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Flat</th>
                        <th>Type</th>
                        <th>Rent / Mo</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentListings)): ?>
                        <tr>
                            <td colspan="4" class="empty-state">No listings found in database.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentListings as $listing): ?>
                            <tr>
                                <td>
                                    <strong><?= e($listing['flat_number']) ?></strong><br>
                                    <small class="text-muted"><?= e($listing['address']) ?></small>
                                </td>
                                <td><?= e($listing['flat_type']) ?> (<?= e($listing['bedrooms']) ?> BHK)</td>
                                <td><strong style="color: var(--primary);"><?= formatCurrency($listing['rent_amount']) ?></strong></td>
                                <td><?= getStatusBadge($listing['listing_status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>



<?php require_once __DIR__ . '/includes/footer.php'; ?>
