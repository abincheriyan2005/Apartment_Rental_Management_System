<?php
/**
 * Property Management Module
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "Property Management";
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

// Handle Add Property Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_property') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: properties.php");
        exit;
    }

    // Role check: Only OWNER can add properties
    if (!hasRole('OWNER')) {
        setFlash('error', "Access denied. Only registered apartment owners can add properties.");
        header("Location: properties.php");
        exit;
    }

    $flatNumber = trim($_POST['flat_number'] ?? '');
    $address    = trim($_POST['address'] ?? '');
    $bedrooms   = (int)($_POST['bedrooms'] ?? 0);
    $flatType   = trim($_POST['flat_type'] ?? '');
    $status     = trim($_POST['status'] ?? 'AVAILABLE');
    $ownerId    = $currentUser['user_id'];

    // Validation
    $errors = [];
    if (empty($flatNumber)) $errors[] = "Flat number is required.";
    if (empty($address)) $errors[] = "Address is required.";
    if ($bedrooms <= 0) $errors[] = "Number of bedrooms must be greater than zero.";
    if (empty($flatType)) $errors[] = "Flat type is required (e.g. 2 BHK, 3 BHK).";

    // Check unique flat_number constraint
    $checkFlatStmt = $pdo->prepare("SELECT COUNT(*) FROM property WHERE flat_number = ?");
    $checkFlatStmt->execute([$flatNumber]);
    if ($checkFlatStmt->fetchColumn() > 0) {
        $errors[] = "A property with Flat Number '$flatNumber' already exists in the database (UNIQUE constraint violation).";
    }

    // Verify owner exists and has role 'OWNER'
    $checkOwnerStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE user_id = ? AND role = 'OWNER'");
    $checkOwnerStmt->execute([$ownerId]);
    if ($checkOwnerStmt->fetchColumn() == 0) {
        $errors[] = "Selected owner is invalid or does not have the 'OWNER' role.";
    }

    if (!empty($errors)) {
        setFlash('error', implode(' ', $errors));
    } else {
        try {
            $pdo->beginTransaction();

            $insertStmt = $pdo->prepare("
                INSERT INTO property (owner_id, flat_number, address, bedrooms, flat_type, status)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insertStmt->execute([$ownerId, $flatNumber, $address, $bedrooms, $flatType, $status]);
            $newPropertyId = (int)$pdo->lastInsertId();

            // Handle optional image upload
            if (!empty($_FILES['property_image']['name']) && $_FILES['property_image']['error'] === UPLOAD_ERR_OK) {
                $fileTmp  = $_FILES['property_image']['tmp_name'];
                $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '', $_FILES['property_image']['name']);
                $destDir  = __DIR__ . '/uploads/';
                if (!is_dir($destDir)) {
                    mkdir($destDir, 0777, true);
                }
                $destPath = $destDir . $fileName;

                if (move_uploaded_file($fileTmp, $destPath)) {
                    $imgPath = 'uploads/' . $fileName;
                    $imgStmt = $pdo->prepare("INSERT INTO property_image (property_id, image_path) VALUES (?, ?)");
                    $imgStmt->execute([$newPropertyId, $imgPath]);
                }
            }

            $pdo->commit();
            setFlash('success', "Property '$flatNumber' registered successfully in the database!");
        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('error', "Database error while adding property: " . $e->getMessage());
        }
    }
    header("Location: properties.php");
    exit;
}

// Handle Delete Property (Authorized Owner only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_property') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: properties.php");
        exit;
    }

    if (!hasRole('OWNER')) {
        setFlash('error', "Access denied. Only registered apartment owners can delete properties.");
        header("Location: properties.php");
        exit;
    }

    $propertyId = (int)($_POST['property_id'] ?? 0);
    $result = deletePropertySafely($propertyId, (int)$currentUser['user_id'], $pdo);

    if ($result['success']) {
        setFlash('success', $result['message']);
    } else {
        setFlash('error', $result['error']);
    }
    header("Location: properties.php");
    exit;
}

// ------------------------------------------------------------------------------
// FETCH PROPERTIES WITH JOINS (users and property_image)
// ------------------------------------------------------------------------------
$filterType = trim($_GET['flat_type'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

$sql = "
    SELECT 
        p.property_id,
        p.owner_id,
        p.flat_number,
        p.address,
        p.bedrooms,
        p.flat_type,
        p.status AS property_status,
        u.name AS owner_name,
        u.email AS owner_email,
        u.phone AS owner_phone,
        pi.image_path,
        l.listing_id,
        l.rent_amount,
        l.token_amount
    FROM property p
    INNER JOIN users u ON p.owner_id = u.user_id
    LEFT JOIN (
        SELECT property_id, MIN(image_path) AS image_path
        FROM property_image
        GROUP BY property_id
    ) pi ON p.property_id = pi.property_id
    LEFT JOIN listing l ON p.property_id = l.property_id
    WHERE 1=1
";

$params = [];
if (!empty($filterType)) {
    $sql .= " AND p.flat_type = ?";
    $params[] = $filterType;
}
if (!empty($filterStatus)) {
    $sql .= " AND p.status = ?";
    $params[] = $filterStatus;
}

$sql .= " ORDER BY p.property_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$properties = $stmt->fetchAll();

// Fetch distinct flat types for filter dropdown
$flatTypesStmt = $pdo->query("SELECT DISTINCT flat_type FROM property ORDER BY flat_type");
$flatTypes = $flatTypesStmt->fetchAll(PDO::FETCH_COLUMN);

// Owners manage their own properties only

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Action Row -->
<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <h2 style="font-size: 1.25rem; font-weight: 700;">Apartment Properties</h2>
        <p style="font-size: 0.8125rem; color: var(--text-secondary);">
            Manage registered properties and apartment units
        </p>
    </div>
    <div>
        <?php if (hasRole('OWNER')): ?>
            <button class="btn btn-primary" data-modal-target="addPropertyModal">
                + Add New Property
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Filters Bar -->
<form method="GET" action="properties.php" class="filter-bar">
    <div class="filter-group">
        <label for="flat_type" class="form-label" style="margin-bottom: 0;">Flat Type:</label>
        <select name="flat_type" id="flat_type" class="form-select" onchange="this.form.submit()">
            <option value="">All Flat Types</option>
            <?php foreach ($flatTypes as $type): ?>
                <option value="<?= e($type) ?>" <?= $filterType === $type ? 'selected' : '' ?>>
                    <?= e($type) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-group">
        <label for="status" class="form-label" style="margin-bottom: 0;">Status:</label>
        <select name="status" id="status" class="form-select" onchange="this.form.submit()">
            <option value="">All Statuses</option>
            <option value="AVAILABLE" <?= $filterStatus === 'AVAILABLE' ? 'selected' : '' ?>>Available</option>
            <option value="RESERVED" <?= $filterStatus === 'RESERVED' ? 'selected' : '' ?>>Reserved</option>
            <option value="RENTED" <?= $filterStatus === 'RENTED' ? 'selected' : '' ?>>Rented</option>
        </select>
    </div>

    <?php if (!empty($filterType) || !empty($filterStatus)): ?>
        <a href="properties.php" class="btn btn-sm btn-outline">Clear Filters</a>
    <?php endif; ?>
</form>

<!-- Properties Cards Grid -->
<?php if (empty($properties)): ?>
    <div class="card">
        <div class="card-body empty-state">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            </svg>
            <p>No property records match the selected criteria.</p>
        </div>
    </div>
<?php else: ?>
    <div class="properties-grid">
        <?php foreach ($properties as $prop): ?>
            <div class="property-card">
                <div class="property-image-box">
                    <img src="<?= getPropertyImageUrl($prop['image_path'] ?? null) ?>" alt="Apartment <?= e($prop['flat_number']) ?>">
                    <div class="property-status-floating">
                        <?= getStatusBadge($prop['property_status']) ?>
                    </div>
                </div>

                <div class="property-details">
                    <h3 class="property-title">Flat <?= e($prop['flat_number']) ?></h3>
                    <p class="property-address">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                            <circle cx="12" cy="10" r="3"></circle>
                        </svg>
                        <?= e($prop['address']) ?>
                    </p>

                    <div class="property-specs">
                        <div class="spec-item">
                            <strong>Type:</strong> <?= e($prop['flat_type']) ?>
                        </div>
                        <div class="spec-item">
                            <strong>Bedrooms:</strong> <?= e($prop['bedrooms']) ?>
                        </div>
                    </div>

                    <div style="font-size: 0.8125rem; color: var(--text-secondary); margin-bottom: 0.75rem;">
                        <strong>Owner:</strong> <?= e($prop['owner_name']) ?> &bull; <?= e($prop['owner_email']) ?>
                    </div>

                    <div class="property-financials">
                        <?php if (!empty($prop['listing_id'])): ?>
                            <div>
                                <span class="rent-tag"><?= formatCurrency($prop['rent_amount']) ?></span>
                                <span class="rent-period">/month</span>
                            </div>
                            <div class="token-tag">
                                Token: <strong><?= formatCurrency($prop['token_amount']) ?></strong>
                            </div>
                        <?php else: ?>
                            <span class="badge badge-secondary">Not Yet Listed</span>
                            <?php if (hasRole('OWNER') && $currentUser['user_id'] == $prop['owner_id']): ?>
                                <a href="listings.php?create_for=<?= $prop['property_id'] ?>" class="btn btn-sm btn-outline">
                                    + Create Listing
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <?php if (hasRole('OWNER') && $currentUser['user_id'] == $prop['owner_id']): ?>
                        <div class="property-card-actions" style="margin-top: 0.75rem; padding-top: 0.75rem; border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;">
                            <?php if (!empty($prop['listing_id'])): ?>
                                <a href="listing_details.php?id=<?= $prop['listing_id'] ?>" class="btn btn-sm btn-outline" style="flex: 1; text-align: center;">
                                    View Listing &rarr;
                                </a>
                            <?php else: ?>
                                <span style="font-size: 0.75rem; color: var(--text-muted);">Unlisted Property</span>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                    onclick="confirmDeleteProperty(<?= $prop['property_id'] ?>, '<?= e($prop['flat_number']) ?>')" 
                                    title="Delete this property">
                                🗑️ Delete Property
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Add Property Modal Form -->
<?php if (hasRole('OWNER')): ?>
<div class="modal-overlay" id="addPropertyModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Register New Apartment Property</h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="properties.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_property">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <div class="modal-body">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="flat_number">Flat Number * (UNIQUE)</label>
                        <input type="text" id="flat_number" name="flat_number" class="form-control" 
                               placeholder="e.g. B-303" required style="width: 100%;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="bedrooms">Bedrooms *</label>
                        <input type="number" id="bedrooms" name="bedrooms" class="form-control" 
                               min="1" max="10" value="2" required style="width: 100%;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="flat_type">Flat Type *</label>
                        <input type="text" id="flat_type" name="flat_type" class="form-control" 
                               placeholder="e.g. 2 BHK or 3 BHK" required style="width: 100%;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="prop_status">Initial Status</label>
                        <select name="status" id="prop_status" class="form-select" style="width: 100%;">
                            <option value="AVAILABLE">AVAILABLE</option>
                            <option value="RESERVED">RESERVED</option>
                            <option value="RENTED">RENTED</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="address">Full Apartment Address *</label>
                    <textarea id="address" name="address" class="form-control" rows="2" 
                              placeholder="e.g. Green Valley Apartments, Near Fort Road, Kannur" required style="width: 100%;"></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label" for="property_image">Property Image (Optional)</label>
                    <input type="file" id="property_image" name="property_image" class="form-control" accept="image/*" style="width: 100%;">
                    <div class="form-hint">Image path will be safely stored in the <code>property_image</code> table.</div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Property Record</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Standalone form for deleting property safely -->
<form id="deletePropertyForm" method="POST" action="properties.php" style="display: none;">
    <input type="hidden" name="action" value="delete_property">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="property_id" id="deletePropertyId" value="">
</form>

<script>
function confirmDeleteProperty(propertyId, flatNumber) {
    if (confirm("Are you sure you want to delete property Flat " + flatNumber + "? This action will permanently remove the property record if no active booking history exists.")) {
        document.getElementById('deletePropertyId').value = propertyId;
        document.getElementById('deletePropertyForm').submit();
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
