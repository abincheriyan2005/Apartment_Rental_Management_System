<?php
/**
 * Listing Management Module
 * Demonstrates INNER JOIN, LEFT JOIN, Filtering, Sorting, and Search
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "Rental Listings";
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

// Handle Add Listing (Owners only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_listing') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listings.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Project Rule: Only apartment owners can create rental listings.");
        header("Location: listings.php");
        exit;
    }

    $propertyId    = (int)($_POST['property_id'] ?? 0);
    $rentAmount    = (float)($_POST['rent_amount'] ?? 0);
    $tokenAmount   = (float)($_POST['token_amount'] ?? 0);
    $availableFrom = trim($_POST['available_from'] ?? '');
    $listingDate   = date('Y-m-d');
    $status        = trim($_POST['status'] ?? 'AVAILABLE');

    $errors = [];
    if ($propertyId <= 0) $errors[] = "Please select a valid property.";
    if ($rentAmount <= 0) $errors[] = "Monthly rent must be greater than zero.";
    if ($tokenAmount <= 0) $errors[] = "Token amount must be greater than zero.";
    if ($tokenAmount > $rentAmount) $errors[] = "Token amount cannot exceed monthly rent amount.";
    if (empty($availableFrom)) $errors[] = "Available from date is required.";
    if ($availableFrom < $listingDate) $errors[] = "Available date cannot be earlier than today ($listingDate).";

    // Verify property ownership: Owners can only list their own properties
    $checkPropStmt = $pdo->prepare("SELECT owner_id FROM property WHERE property_id = ?");
    $checkPropStmt->execute([$propertyId]);
    $ownerId = $checkPropStmt->fetchColumn();
    if ($ownerId != $currentUser['user_id']) {
        $errors[] = "You can only create listings for properties you own.";
    }

    // Verify property doesn't already have an active listing (1:1 relationship in schema)
    $checkExistingStmt = $pdo->prepare("SELECT COUNT(*) FROM listing WHERE property_id = ?");
    $checkExistingStmt->execute([$propertyId]);
    if ($checkExistingStmt->fetchColumn() > 0) {
        $errors[] = "This property already has an active listing record (1:1 relationship).";
    }

    if (!empty($errors)) {
        setFlash('error', implode(' ', $errors));
    } else {
        try {
            $pdo->beginTransaction();

            $insertStmt = $pdo->prepare("
                INSERT INTO listing (property_id, rent_amount, token_amount, listing_date, available_from, status)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insertStmt->execute([$propertyId, $rentAmount, $tokenAmount, $listingDate, $availableFrom, $status]);
            $newListingId = (int)$pdo->lastInsertId();

            // Process uploaded apartment images
            $photoCount = 0;
            if (!empty($_FILES['property_images']['name']) && !empty($_FILES['property_images']['name'][0])) {
                $uploadRes = validateAndUploadPropertyImages($_FILES['property_images'], $propertyId, $pdo);
                $photoCount = $uploadRes['count'];
                if (!empty($uploadRes['errors'])) {
                    setFlash('warning', "Listing created, but some images had issues: " . implode(' ', $uploadRes['errors']));
                } else {
                    setFlash('success', "Rental listing and $photoCount photo(s) created successfully!");
                }
            } else {
                setFlash('success', "Rental listing created successfully!");
            }

            $pdo->commit();
            header("Location: listing_details.php?id=$newListingId");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('error', "Database error while adding listing: " . $e->getMessage());
        }
    }
    header("Location: listings.php");
    exit;
}

// Handle Send Enquiry from Tenant
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_enquiry') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listings.php");
        exit;
    }

    $listingId = (int)($_POST['listing_id'] ?? 0);
    $message   = trim($_POST['message'] ?? '');

    if (empty($message)) {
        setFlash('error', "Enquiry message cannot be empty.");
    } elseif ($listingId <= 0) {
        setFlash('error', "Invalid listing selected.");
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO enquiry (user_id, listing_id, message, status)
                VALUES (?, ?, ?, 'PENDING')
            ");
            $stmt->execute([$currentUser['user_id'], $listingId, $message]);
            setFlash('success', "Your enquiry has been submitted to the apartment owner successfully!");
            header("Location: enquiries.php");
            exit;
        } catch (Exception $e) {
            setFlash('error', "Database error submitting enquiry: " . $e->getMessage());
        }
    }
    header("Location: listings.php");
    exit;
}

// Handle Delete Listing (Authorized Owner only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_listing') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listings.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Access denied. Only registered apartment owners can delete listings.");
        header("Location: listings.php");
        exit;
    }

    $listingId = (int)($_POST['listing_id'] ?? 0);
    $result = deleteListingSafely($listingId, (int)$currentUser['user_id'], $pdo);

    if ($result['success']) {
        setFlash('success', $result['message']);
    } else {
        setFlash('error', $result['error']);
    }
    header("Location: listings.php");
    exit;
}

// Handle Deactivate Listing (Authorized Owner only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'deactivate_listing') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listings.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Access denied. Only registered apartment owners can deactivate listings.");
        header("Location: listings.php");
        exit;
    }

    $listingId = (int)($_POST['listing_id'] ?? 0);
    $result = deactivateListingSafely($listingId, (int)$currentUser['user_id'], $pdo);

    if ($result['success']) {
        setFlash('success', $result['message']);
    } else {
        setFlash('error', $result['error']);
    }
    header("Location: listings.php");
    exit;
}

// ------------------------------------------------------------------------------
// QUERY LISTINGS (Demonstrating INNER JOIN, LEFT JOIN, Filtering & Sorting)
// ------------------------------------------------------------------------------
$searchKeyword = trim($_GET['search'] ?? '');
$filterStatus  = trim($_GET['status'] ?? '');
$filterMaxRent = (float)($_GET['max_rent'] ?? 0);
$sortBy        = trim($_GET['sort'] ?? 'newest');

$sql = "
    SELECT 
        l.listing_id,
        l.property_id,
        l.rent_amount,
        l.token_amount,
        l.listing_date,
        l.available_from,
        l.status AS listing_status,
        p.flat_number,
        p.address,
        p.bedrooms,
        p.flat_type,
        u.user_id AS owner_id,
        u.name AS owner_name,
        u.email AS owner_email,
        u.phone AS owner_phone,
        pi.image_path,
        (SELECT COUNT(*) FROM property_image pi2 WHERE pi2.property_id = p.property_id) AS total_photos,
        (SELECT COUNT(*) FROM enquiry e WHERE e.listing_id = l.listing_id) AS enquiry_count
    FROM listing l
    INNER JOIN property p ON l.property_id = p.property_id
    INNER JOIN users u ON p.owner_id = u.user_id
    LEFT JOIN (
        SELECT property_id, MIN(image_path) AS image_path
        FROM property_image
        GROUP BY property_id
    ) pi ON p.property_id = pi.property_id
    WHERE 1=1
";

$params = [];

if (!empty($searchKeyword)) {
    $sql .= " AND (p.flat_number LIKE ? OR p.address LIKE ? OR p.flat_type LIKE ?)";
    $like = '%' . $searchKeyword . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if (!empty($filterStatus)) {
    $sql .= " AND l.status = ?";
    $params[] = $filterStatus;
}

if ($filterMaxRent > 0) {
    $sql .= " AND l.rent_amount <= ?";
    $params[] = $filterMaxRent;
}

// Sorting logic
switch ($sortBy) {
    case 'rent_asc':
        $sql .= " ORDER BY l.rent_amount ASC";
        break;
    case 'rent_desc':
        $sql .= " ORDER BY l.rent_amount DESC";
        break;
    case 'oldest':
        $sql .= " ORDER BY l.listing_id ASC";
        break;
    case 'newest':
    default:
        $sql .= " ORDER BY l.listing_id DESC";
        break;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();

// Fetch unlisted properties for the "Add Listing" modal (Owners manage only their own properties)
$unlistedProperties = [];
if (hasRole('OWNER')) {
    $unlistedPropStmt = $pdo->prepare("
        SELECT p.property_id, p.flat_number, p.address, p.flat_type, p.owner_id, u.name AS owner_name
        FROM property p
        INNER JOIN users u ON p.owner_id = u.user_id
        WHERE p.property_id NOT IN (SELECT property_id FROM listing)
          AND p.owner_id = ?
        ORDER BY p.flat_number ASC
    ");
    $unlistedPropStmt->execute([(int)$currentUser['user_id']]);
    $unlistedProperties = $unlistedPropStmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Action Row -->
<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <h2 style="font-size: 1.25rem; font-weight: 700;">Rental Listings</h2>
        <p style="font-size: 0.8125rem; color: var(--text-secondary);">
            Browse verified apartment rentals and submit booking enquiries
        </p>
    </div>
    <div>
        <?php if (hasRole('OWNER')): ?>
            <button class="btn btn-primary" data-modal-target="addListingModal">
                + Create New Listing
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Search & Filter Controls -->
<form method="GET" action="listings.php" class="filter-bar">
    <div class="filter-group" style="flex: 1; min-width: 220px;">
        <input type="text" name="search" class="form-control" placeholder="Search flat, address, or type..." 
               value="<?= e($searchKeyword) ?>" style="width: 100%;">
    </div>

    <div class="filter-group">
        <label for="status" class="form-label" style="margin-bottom: 0;">Status:</label>
        <select name="status" id="status" class="form-select">
            <option value="">All Statuses</option>
            <option value="AVAILABLE" <?= $filterStatus === 'AVAILABLE' ? 'selected' : '' ?>>Available</option>
            <option value="RESERVED" <?= $filterStatus === 'RESERVED' ? 'selected' : '' ?>>Reserved</option>
            <option value="RENTED" <?= $filterStatus === 'RENTED' ? 'selected' : '' ?>>Rented</option>
            <option value="CLOSED" <?= $filterStatus === 'CLOSED' ? 'selected' : '' ?>>Closed</option>
        </select>
    </div>

    <div class="filter-group">
        <label for="max_rent" class="form-label" style="margin-bottom: 0;">Max Rent:</label>
        <select name="max_rent" id="max_rent" class="form-select">
            <option value="">Any Budget</option>
            <option value="16000" <?= $filterMaxRent == 16000 ? 'selected' : '' ?>>Up to ₹16,000</option>
            <option value="18000" <?= $filterMaxRent == 18000 ? 'selected' : '' ?>>Up to ₹18,000</option>
            <option value="25000" <?= $filterMaxRent == 25000 ? 'selected' : '' ?>>Up to ₹25,000</option>
        </select>
    </div>

    <div class="filter-group">
        <label for="sort" class="form-label" style="margin-bottom: 0;">Sort By:</label>
        <select name="sort" id="sort" class="form-select">
            <option value="newest" <?= $sortBy === 'newest' ? 'selected' : '' ?>>Newest First</option>
            <option value="rent_asc" <?= $sortBy === 'rent_asc' ? 'selected' : '' ?>>Rent: Low to High</option>
            <option value="rent_desc" <?= $sortBy === 'rent_desc' ? 'selected' : '' ?>>Rent: High to Low</option>
        </select>
    </div>

    <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
    <?php if (!empty($searchKeyword) || !empty($filterStatus) || $filterMaxRent > 0 || $sortBy !== 'newest'): ?>
        <a href="listings.php" class="btn btn-sm btn-outline">Reset</a>
    <?php endif; ?>
</form>

<!-- Listings Display (Responsive Property Cards) -->
<?php if (empty($listings)): ?>
    <div class="card">
        <div class="card-body empty-state">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
            </svg>
            <p>No listings matched your search criteria.</p>
        </div>
    </div>
<?php else: ?>
    <div class="properties-grid">
        <?php foreach ($listings as $item): ?>
            <div class="property-card">
                <div class="property-image-box">
                    <img src="<?= getPropertyImageUrl($item['image_path'] ?? null) ?>" alt="Apartment <?= e($item['flat_number']) ?>">
                    <div class="property-status-floating">
                        <?= getStatusBadge($item['listing_status']) ?>
                    </div>
                    <?php if (!empty($item['total_photos']) && $item['total_photos'] > 0): ?>
                        <span style="position: absolute; bottom: 8px; right: 8px; font-size: 0.6875rem; font-weight: 600; background: rgba(15, 23, 42, 0.78); color: #fff; padding: 2px 7px; border-radius: 9999px; backdrop-filter: blur(4px);">
                            📷 <?= $item['total_photos'] ?> <?= $item['total_photos'] == 1 ? 'Photo' : 'Photos' ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="property-details">
                    <h3 class="property-title">Flat <?= e($item['flat_number']) ?></h3>
                    <p class="property-address">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                            <circle cx="12" cy="10" r="3"></circle>
                        </svg>
                        <?= e($item['address']) ?>
                    </p>

                    <div class="property-specs">
                        <div class="spec-item">
                            <strong>Type:</strong> <?= e($item['flat_type']) ?>
                        </div>
                        <div class="spec-item">
                            <strong>Bedrooms:</strong> <?= e($item['bedrooms']) ?>
                        </div>
                    </div>

                    <div style="font-size: 0.8125rem; color: var(--text-secondary); margin-bottom: 0.5rem;">
                        <strong>Owner:</strong> <?= e($item['owner_name']) ?> &bull; <?= e($item['owner_phone'] ?? $item['owner_email']) ?>
                    </div>

                    <div style="font-size: 0.75rem; color: var(--text-muted); margin-bottom: 1rem;">
                        Available From: <strong><?= formatDate($item['available_from'], 'd M Y') ?></strong> &bull;
                        Enquiries: <strong><?= $item['enquiry_count'] ?></strong>
                    </div>

                    <div class="property-financials">
                        <div>
                            <span class="rent-tag"><?= formatCurrency($item['rent_amount']) ?></span>
                            <span class="rent-period">/month</span>
                        </div>
                        <div class="token-tag">
                            Token: <strong><?= formatCurrency($item['token_amount']) ?></strong>
                        </div>
                    </div>

                    <div class="property-actions">
                        <a href="listing_details.php?id=<?= $item['listing_id'] ?>" class="btn btn-sm btn-outline" style="width: 100%; margin-bottom: 0.5rem; display: flex; align-items: center; justify-content: center; gap: 0.35rem;">
                            <span>View Photos & Details</span> &rarr;
                        </a>
                        <?php if ($item['listing_status'] === 'AVAILABLE'): ?>
                            <?php if (hasRole('USER')): ?>
                                <button class="btn btn-sm btn-primary" style="width: 100%;" 
                                        onclick="openEnquiryModal(<?= $item['listing_id'] ?>, 'Flat <?= e($item['flat_number']) ?>')">
                                    Send Enquiry &rarr;
                                </button>
                            <?php elseif (hasRole('OWNER') && $currentUser['user_id'] == $item['owner_id']): ?>
                                <div style="display: flex; gap: 0.5rem; width: 100%;">
                                    <a href="listing_details.php?id=<?= $item['listing_id'] ?>" class="btn btn-sm btn-secondary" style="flex: 1; text-align: center;">
                                        ✏️ Edit
                                    </a>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                            onclick="confirmDeleteListing(<?= $item['listing_id'] ?>, '<?= e($item['flat_number']) ?>')" 
                                            title="Delete Listing">
                                        🗑️ Delete
                                    </button>
                                </div>
                            <?php else: ?>
                                <span class="badge badge-secondary" style="width: 100%; text-align: center; padding: 0.5rem;">Listed by Another Owner</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; width: 100%;">
                                <span class="badge badge-secondary" style="flex: 1; text-align: center; padding: 0.5rem;">
                                    <?= e($item['listing_status']) ?>
                                </span>
                                <?php if (hasRole('OWNER') && $currentUser['user_id'] == $item['owner_id']): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                            onclick="confirmDeleteListing(<?= $item['listing_id'] ?>, '<?= e($item['flat_number']) ?>')" 
                                            title="Delete Listing">
                                        🗑️ Delete
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Create Listing Modal -->
<?php if (hasRole('OWNER')): ?>
<div class="modal-overlay" id="addListingModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Create Rental Listing</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="listings.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_listing">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="property_id">Select Unlisted Property *</label>
                    <select name="property_id" id="property_id" class="form-select" style="width: 100%;" required>
                        <?php if (empty($unlistedProperties)): ?>
                            <option value="">No unlisted properties available</option>
                        <?php else: ?>
                            <?php foreach ($unlistedProperties as $up): ?>
                                <option value="<?= $up['property_id'] ?>">
                                    Flat <?= e($up['flat_number']) ?> &mdash; <?= e($up['flat_type']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <div class="form-hint">Enforces 1:1 relationship with <code>property</code> table.</div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="rent_amount">Monthly Rent (₹) *</label>
                        <input type="number" id="rent_amount" name="rent_amount" class="form-control" 
                               min="1000" step="500" placeholder="e.g. 15000" required style="width: 100%;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="token_amount">Booking Token Amount (₹) *</label>
                        <input type="number" id="token_amount" name="token_amount" class="form-control" 
                               min="500" step="500" placeholder="e.g. 5000" required style="width: 100%;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="available_from">Available From *</label>
                        <input type="date" id="available_from" name="available_from" class="form-control" 
                               value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required style="width: 100%;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="list_status">Initial Status</label>
                        <select name="status" id="list_status" class="form-select" style="width: 100%;">
                            <option value="AVAILABLE">AVAILABLE</option>
                            <option value="RESERVED">RESERVED</option>
                        </select>
                    </div>
                </div>

                <!-- Apartment Photos Section -->
                <div class="apartment-photos-section">
                    <div class="photo-upload-dropzone">
                        <label class="form-label" style="font-weight: 700; font-size: 0.95rem; margin-bottom: 0.25rem;">
                            Apartment Photos
                        </label>
                        <p style="font-size: 0.8125rem; color: var(--text-secondary); margin-bottom: 0.75rem;">
                            Select photos of the apartment, rooms, kitchen, bathroom, and building exterior.
                        </p>
                        <input type="file" id="newPropertyImagesInput" name="property_images[]" multiple 
                               accept="image/jpeg,image/png,image/webp" style="display: none;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('newPropertyImagesInput').click()">
                            📷 Choose Photos to Upload
                        </button>
                        <span style="font-size: 0.75rem; color: var(--text-muted); display: block; margin-top: 0.5rem;">
                            Supported formats: <strong>JPEG, PNG, WebP</strong> &bull; Max <strong>5 MB</strong> per photo &bull; Up to 10 photos
                        </span>
                    </div>

                    <!-- Client-side Validation Error Box -->
                    <div id="newImageValidationError" class="alert alert-danger" style="display: none; margin-top: 0.75rem; font-size: 0.8125rem;"></div>

                    <!-- Live Preview Grid with Removal Buttons -->
                    <div id="newSelectedImagesPreviewGrid" class="photo-preview-grid" style="display: none;"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary" <?= empty($unlistedProperties) ? 'disabled' : '' ?>>
                    Save Listing
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Send Enquiry Modal (For Registered Tenants) -->
<div class="modal-overlay" id="enquiryModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title" id="enquiryModalTitle">Send Rental Enquiry</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="listings.php">
            <input type="hidden" name="action" value="send_enquiry">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <input type="hidden" name="listing_id" id="enquiryListingId" value="">

            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="enquiryMessage">Your Message to Owner *</label>
                    <textarea id="enquiryMessage" name="message" class="form-control" rows="4" 
                              placeholder="e.g. I am interested in renting this apartment. Is it available for immediate move-in?" 
                              required style="width: 100%;"></textarea>
                    <div class="form-hint">Stores enquiry record linked to your registered user account.</div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Enquiry</button>
            </div>
        </form>
    </div>
</div>

<?php if (hasRole('OWNER')): ?>
<!-- Standalone form for deleting listing -->
<form id="deleteListingForm" method="POST" action="listings.php" style="display: none;">
    <input type="hidden" name="action" value="delete_listing">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="listing_id" id="deleteListingId" value="">
</form>

<script>
function confirmDeleteListing(listingId, flatNumber) {
    if (confirm("Are you sure you want to delete this listing for Flat " + flatNumber + "? This action may affect its related records.")) {
        document.getElementById('deleteListingId').value = listingId;
        document.getElementById('deleteListingForm').submit();
    }
}
</script>
<?php endif; ?>

<script>
function openEnquiryModal(listingId, flatTitle) {
    document.getElementById('enquiryListingId').value = listingId;
    document.getElementById('enquiryModalTitle').innerText = 'Send Enquiry for ' + flatTitle;
    document.getElementById('enquiryModal').classList.add('active');
}

document.addEventListener('DOMContentLoaded', function () {
    initImageUploadPreview('newPropertyImagesInput', 'newSelectedImagesPreviewGrid', 'newImageValidationError');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
