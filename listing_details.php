<?php
/**
 * Listing Details & Photo Gallery Page
 * Apartment Rental Management System (ARMS)
 */

$pageTitle = "Apartment Details & Photos";
require_once __DIR__ . '/includes/auth.php';
requireLogin();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = getDBConnection();
$currentUser = getCurrentUser();

$listingId = (int)($_GET['id'] ?? 0);
if ($listingId <= 0) {
    setFlash('error', "Invalid listing selected.");
    header("Location: listings.php");
    exit;
}

// Fetch Listing, Property, and Owner Details
$stmt = $pdo->prepare("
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
        p.status AS property_status,
        u.user_id AS owner_id,
        u.name AS owner_name,
        u.email AS owner_email,
        u.phone AS owner_phone
    FROM listing l
    INNER JOIN property p ON l.property_id = p.property_id
    INNER JOIN users u ON p.owner_id = u.user_id
    WHERE l.listing_id = ?
");
$stmt->execute([$listingId]);
$listing = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$listing) {
    setFlash('error', "Listing not found in database.");
    header("Location: listings.php");
    exit;
}

$isOwner = (hasRole('OWNER') && $currentUser['user_id'] == $listing['owner_id']);

// Handle Edit Listing POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_listing') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    if (!$isOwner) {
        setFlash('error', "Access denied. You can only edit your own listings.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    $rentAmount    = (float)($_POST['rent_amount'] ?? 0);
    $tokenAmount   = (float)($_POST['token_amount'] ?? 0);
    $availableFrom = trim($_POST['available_from'] ?? '');
    $status        = trim($_POST['status'] ?? 'AVAILABLE');

    $errors = [];
    if ($rentAmount <= 0) $errors[] = "Monthly rent must be greater than zero.";
    if ($tokenAmount <= 0) $errors[] = "Token amount must be greater than zero.";
    if ($tokenAmount > $rentAmount) $errors[] = "Token amount cannot exceed monthly rent amount.";
    if (empty($availableFrom)) $errors[] = "Available from date is required.";
    if (!in_array($status, ['AVAILABLE', 'RESERVED', 'RENTED', 'CLOSED'])) $errors[] = "Invalid listing status.";

    if (!empty($errors)) {
        setFlash('error', implode(' ', $errors));
    } else {
        try {
            $pdo->beginTransaction();

            $updateStmt = $pdo->prepare("
                UPDATE listing 
                SET rent_amount = ?, token_amount = ?, available_from = ?, status = ?
                WHERE listing_id = ?
            ");
            $updateStmt->execute([$rentAmount, $tokenAmount, $availableFrom, $status, $listingId]);

            // Process any newly uploaded images
            if (!empty($_FILES['property_images']['name']) && !empty($_FILES['property_images']['name'][0])) {
                $uploadRes = validateAndUploadPropertyImages($_FILES['property_images'], (int)$listing['property_id'], $pdo);
                if (!empty($uploadRes['errors'])) {
                    setFlash('warning', "Listing updated, but some images were rejected: " . implode(' ', $uploadRes['errors']));
                } else {
                    setFlash('success', "Listing and " . $uploadRes['count'] . " new photo(s) updated successfully!");
                }
            } else {
                setFlash('success', "Listing details updated successfully!");
            }

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('error', "Database error updating listing: " . $e->getMessage());
        }
    }
    header("Location: listing_details.php?id=$listingId");
    exit;
}

// Handle Delete Image POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_image') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    if (!$isOwner) {
        setFlash('error', "Access denied. You can only remove images from your own properties.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    $imageId = (int)($_POST['image_id'] ?? 0);
    $delResult = deletePropertyImage($imageId, (int)$currentUser['user_id'], $pdo);

    if ($delResult['success']) {
        setFlash('success', $delResult['message']);
    } else {
        setFlash('error', $delResult['error'] ?? "Failed to delete image.");
    }
    header("Location: listing_details.php?id=$listingId");
    exit;
}

// Handle Delete Listing (Authorized Owner only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_listing') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    if (!$isOwner) {
        setFlash('error', "Access denied. You can only delete your own listings.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    $result = deleteListingSafely($listingId, (int)$currentUser['user_id'], $pdo);

    if ($result['success']) {
        setFlash('success', $result['message']);
        header("Location: listings.php");
        exit;
    } else {
        setFlash('error', $result['error']);
        header("Location: listing_details.php?id=$listingId");
        exit;
    }
}

// Handle Deactivate Listing (Authorized Owner only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'deactivate_listing') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    if (!$isOwner) {
        setFlash('error', "Access denied. You can only deactivate your own listings.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    $result = deactivateListingSafely($listingId, (int)$currentUser['user_id'], $pdo);

    if ($result['success']) {
        setFlash('success', $result['message']);
    } else {
        setFlash('error', $result['error']);
    }
    header("Location: listing_details.php?id=$listingId");
    exit;
}

// Handle Send Enquiry from Tenant
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_enquiry') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', "Security token validation failed.");
        header("Location: listing_details.php?id=$listingId");
        exit;
    }

    $message = trim($_POST['message'] ?? '');
    if (empty($message)) {
        setFlash('error', "Enquiry message cannot be empty.");
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO enquiry (user_id, listing_id, message, status, enquiry_date)
                VALUES (?, ?, ?, 'PENDING', NOW())
            ");
            $stmt->execute([$currentUser['user_id'], $listingId, $message]);
            setFlash('success', "Your enquiry has been submitted to the apartment owner successfully!");
            header("Location: enquiries.php");
            exit;
        } catch (Exception $e) {
            setFlash('error', "Database error submitting enquiry: " . $e->getMessage());
        }
    }
    header("Location: listing_details.php?id=$listingId");
    exit;
}

// Fetch all images for this property
$images = getPropertyImages((int)$listing['property_id'], $pdo);
$pageTitle = "Flat " . e($listing['flat_number']) . " &bull; Details & Photos";

require_once __DIR__ . '/includes/header.php';
?>

<!-- Breadcrumbs & Header Row -->
<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
        <div style="font-size: 0.8125rem; color: var(--text-secondary); margin-bottom: 0.25rem;">
            <a href="listings.php" style="color: var(--primary); text-decoration: none;">&larr; Back to Listings</a>
            <span style="margin: 0 0.5rem;">/</span>
            <span>Flat <?= e($listing['flat_number']) ?></span>
        </div>
        <h2 style="font-size: 1.35rem; font-weight: 700;">
            Flat <?= e($listing['flat_number']) ?> &mdash; <?= e($listing['flat_type']) ?> (<?= e($listing['bedrooms']) ?> BHK)
        </h2>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <?php if ($isOwner): ?>
            <button class="btn btn-primary" data-modal-target="editListingModal">
                ✏️ Edit Listing & Photos
            </button>
            <?php if ($listing['listing_status'] !== 'CLOSED'): ?>
                <button type="button" class="btn btn-outline" onclick="confirmDeactivateListing(<?= $listing['listing_id'] ?>, '<?= e($listing['flat_number']) ?>')">
                    ⏸️ Deactivate
                </button>
            <?php endif; ?>
            <button type="button" class="btn btn-danger" onclick="confirmDeleteListing(<?= $listing['listing_id'] ?>, '<?= e($listing['flat_number']) ?>')">
                🗑️ Delete Listing
            </button>
        <?php elseif (hasRole('USER') && $listing['listing_status'] === 'AVAILABLE'): ?>
            <button class="btn btn-primary" data-modal-target="enquiryModal">
                ✉️ Send Rental Enquiry
            </button>
        <?php endif; ?>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1fr; gap: 1.5rem;">
    <!-- Gallery Card -->
    <div class="listing-gallery-card">
        <?php if (!empty($images)): ?>
            <div class="gallery-viewport">
                <img id="galleryMainImg" src="<?= e($images[0]['image_path']) ?>" alt="Apartment Flat <?= e($listing['flat_number']) ?>">
                <?php if (count($images) > 1): ?>
                    <button type="button" class="gallery-nav-btn prev" id="galleryPrevBtn" aria-label="Previous Photo">&#8249;</button>
                    <button type="button" class="gallery-nav-btn next" id="galleryNextBtn" aria-label="Next Photo">&#8250;</button>
                <?php endif; ?>
                <div class="gallery-counter-badge" id="galleryCounter">
                    1 / <?= count($images) ?> Photos
                </div>
            </div>

            <!-- Thumbnail Strip -->
            <?php if (count($images) > 1): ?>
                <div class="gallery-thumbs-strip" id="galleryThumbsStrip">
                    <?php foreach ($images as $idx => $img): ?>
                        <div class="gallery-thumb-item <?= $idx === 0 ? 'active' : '' ?>" 
                             data-index="<?= $idx ?>" 
                             data-full-src="<?= e($img['image_path']) ?>">
                            <img src="<?= e($img['image_path']) ?>" alt="Thumbnail <?= $idx + 1 ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="gallery-viewport" style="background: #f1f5f9; min-height: 280px; flex-direction: column; gap: 0.75rem;">
                <img src="<?= getPropertyImageUrl(null) ?>" alt="Placeholder" style="max-width: 140px; height: auto; opacity: 0.6;">
                <p style="color: var(--text-muted); font-size: 0.875rem; margin: 0;">No photos uploaded for this apartment yet.</p>
                <?php if ($isOwner): ?>
                    <button class="btn btn-sm btn-outline" data-modal-target="editListingModal" style="margin-top: 0.5rem;">
                        + Upload Apartment Photos
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Apartment Info & Specifications Grid -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem;">
        <!-- Rental Details Card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Rental Terms & Availability</h3>
                <div><?= getStatusBadge($listing['listing_status']) ?></div>
            </div>
            <div class="card-body">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.25rem;">
                    <div>
                        <span style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; font-weight: 600;">Monthly Rent</span>
                        <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary);">
                            <?= formatCurrency($listing['rent_amount']) ?>
                            <span style="font-size: 0.8125rem; font-weight: 400; color: var(--text-muted);">/month</span>
                        </div>
                    </div>
                    <div>
                        <span style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; font-weight: 600;">Token Amount</span>
                        <div style="font-size: 1.25rem; font-weight: 700; color: #4338ca;">
                            <?= formatCurrency($listing['token_amount']) ?>
                        </div>
                    </div>
                </div>

                <div style="border-top: 1px solid var(--border-color); padding-top: 1rem; font-size: 0.875rem;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span style="color: var(--text-secondary);">Available From:</span>
                        <strong><?= formatDate($listing['available_from'], 'd M Y') ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <span style="color: var(--text-secondary);">Listed Date:</span>
                        <strong><?= formatDate($listing['listing_date'], 'd M Y') ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Listing ID:</span>
                        <code>#<?= $listing['listing_id'] ?></code>
                    </div>
                </div>
            </div>
        </div>

        <!-- Property Specifications Card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Property Details</h3>
                <span class="badge badge-primary"><?= e($listing['flat_type']) ?></span>
            </div>
            <div class="card-body">
                <div style="margin-bottom: 1rem;">
                    <span style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; font-weight: 600;">Address</span>
                    <p style="font-size: 0.95rem; font-weight: 500; margin-top: 0.25rem;">
                        <?= e($listing['address']) ?>
                    </p>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; border-top: 1px solid var(--border-color); padding-top: 1rem; font-size: 0.875rem;">
                    <div>
                        <span style="color: var(--text-secondary);">Flat Number:</span><br>
                        <strong><?= e($listing['flat_number']) ?></strong>
                    </div>
                    <div>
                        <span style="color: var(--text-secondary);">Bedrooms:</span><br>
                        <strong><?= e($listing['bedrooms']) ?> BHK</strong>
                    </div>
                </div>

                <div style="border-top: 1px solid var(--border-color); margin-top: 1rem; padding-top: 1rem;">
                    <span style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; font-weight: 600;">Owner Contact</span>
                    <div style="font-size: 0.875rem; margin-top: 0.25rem;">
                        <strong><?= e($listing['owner_name']) ?></strong> &bull; <?= e($listing['owner_phone'] ?? 'No phone provided') ?><br>
                        <small style="color: var(--text-muted);"><?= e($listing['owner_email']) ?></small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Listing & Photos Modal (For Authorized Owner) -->
<?php if ($isOwner): ?>
<div class="modal-overlay" id="editListingModal">
    <div class="modal-dialog" style="max-width: 650px;">
        <div class="modal-header">
            <h3 class="modal-title">Edit Listing & Photos &mdash; Flat <?= e($listing['flat_number']) ?></h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="listing_details.php?id=<?= $listingId ?>" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit_listing">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <div class="modal-body">
                <!-- Pricing and Date Inputs -->
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="edit_rent_amount">Monthly Rent (₹) *</label>
                        <input type="number" id="edit_rent_amount" name="rent_amount" class="form-control" 
                               value="<?= (int)$listing['rent_amount'] ?>" min="1000" step="500" required style="width: 100%;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_token_amount">Booking Token (₹) *</label>
                        <input type="number" id="edit_token_amount" name="token_amount" class="form-control" 
                               value="<?= (int)$listing['token_amount'] ?>" min="500" step="500" required style="width: 100%;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="edit_available_from">Available From *</label>
                        <input type="date" id="edit_available_from" name="available_from" class="form-control" 
                               value="<?= e($listing['available_from']) ?>" required style="width: 100%;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_status">Listing Status *</label>
                        <select name="status" id="edit_status" class="form-select" style="width: 100%;">
                            <option value="AVAILABLE" <?= $listing['listing_status'] === 'AVAILABLE' ? 'selected' : '' ?>>AVAILABLE</option>
                            <option value="RESERVED" <?= $listing['listing_status'] === 'RESERVED' ? 'selected' : '' ?>>RESERVED</option>
                            <option value="RENTED" <?= $listing['listing_status'] === 'RENTED' ? 'selected' : '' ?>>RENTED</option>
                            <option value="CLOSED" <?= $listing['listing_status'] === 'CLOSED' ? 'selected' : '' ?>>CLOSED</option>
                        </select>
                    </div>
                </div>

                <!-- Existing Photos Section -->
                <?php if (!empty($images)): ?>
                    <div style="margin-top: 1rem;">
                        <label class="form-label" style="font-weight: 600;">Current Uploaded Photos (<?= count($images) ?>)</label>
                        <div class="existing-photos-grid">
                            <?php foreach ($images as $img): ?>
                                <div class="existing-photo-card">
                                    <img src="<?= e($img['image_path']) ?>" alt="Photo">
                                    <button type="button" class="btn-delete-photo" 
                                            onclick="deletePhotoItem(<?= $img['image_id'] ?>)" 
                                            title="Delete this photo">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Apartment Photos Upload Section -->
                <div class="apartment-photos-section">
                    <div class="photo-upload-dropzone">
                        <label class="form-label" style="font-weight: 700; font-size: 0.95rem; margin-bottom: 0.25rem;">
                            Apartment Photos
                        </label>
                        <p style="font-size: 0.8125rem; color: var(--text-secondary); margin-bottom: 0.75rem;">
                            Select photos of the apartment, rooms, kitchen, bathroom, and building exterior.
                        </p>
                        <input type="file" id="editPropertyImagesInput" name="property_images[]" multiple 
                               accept="image/jpeg,image/png,image/webp" style="display: none;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('editPropertyImagesInput').click()">
                            📷 Choose Photos to Upload
                        </button>
                        <span style="font-size: 0.75rem; color: var(--text-muted); display: block; margin-top: 0.5rem;">
                            Supported formats: <strong>JPEG, PNG, WebP</strong> &bull; Max <strong>5 MB</strong> per photo &bull; Up to 10 photos
                        </span>
                    </div>

                    <!-- Client-side Validation Error Box -->
                    <div id="editImageValidationError" class="alert alert-danger" style="display: none; margin-top: 0.75rem; font-size: 0.8125rem;"></div>

                    <!-- Live Preview Grid with Removal Buttons -->
                    <div id="editSelectedImagesPreviewGrid" class="photo-preview-grid" style="display: none;"></div>
                </div>
            </div>

            <div class="modal-footer" style="display: flex; justify-content: space-between; align-items: center;">
                <button type="button" class="btn btn-outline-danger btn-sm" onclick="confirmDeleteListing(<?= $listing['listing_id'] ?>, '<?= e($listing['flat_number']) ?>')">
                    🗑️ Delete Listing
                </button>
                <div style="display: flex; gap: 0.5rem;">
                    <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Listing</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Standalone form for deleting individual photo -->
<form id="deletePhotoForm" method="POST" action="listing_details.php?id=<?= $listingId ?>" style="display: none;">
    <input type="hidden" name="action" value="delete_image">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
    <input type="hidden" name="image_id" id="deletePhotoId" value="">
</form>

<!-- Standalone form for deleting listing -->
<form id="deleteListingForm" method="POST" action="listing_details.php?id=<?= $listingId ?>" style="display: none;">
    <input type="hidden" name="action" value="delete_listing">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
</form>

<!-- Standalone form for deactivating listing -->
<form id="deactivateListingForm" method="POST" action="listing_details.php?id=<?= $listingId ?>" style="display: none;">
    <input type="hidden" name="action" value="deactivate_listing">
    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
</form>

<script>
function deletePhotoItem(imageId) {
    if (confirm("Are you sure you want to remove this photo from the apartment listing?")) {
        document.getElementById('deletePhotoId').value = imageId;
        document.getElementById('deletePhotoForm').submit();
    }
}

function confirmDeleteListing(listingId, flatNumber) {
    if (confirm("Are you sure you want to delete this listing for Flat " + flatNumber + "? This action may affect its related records.")) {
        document.getElementById('deleteListingForm').submit();
    }
}

function confirmDeactivateListing(listingId, flatNumber) {
    if (confirm("Are you sure you want to deactivate (close) the listing for Flat " + flatNumber + "? It will no longer accept new enquiries.")) {
        document.getElementById('deactivateListingForm').submit();
    }
}
</script>
<?php endif; ?>

<!-- Send Enquiry Modal (For Registered Tenants) -->
<?php if (hasRole('USER')): ?>
<div class="modal-overlay" id="enquiryModal">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 class="modal-title">Send Rental Enquiry &mdash; Flat <?= e($listing['flat_number']) ?></h3>
            <button class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="listing_details.php?id=<?= $listingId ?>">
            <input type="hidden" name="action" value="send_enquiry">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="enquiryMessage">Your Message to Owner *</label>
                    <textarea id="enquiryMessage" name="message" class="form-control" rows="4" 
                              placeholder="e.g. Hello, I am interested in Flat <?= e($listing['flat_number']) ?>. Is it available for a site visit this week?" 
                              required style="width: 100%;"></textarea>
                    <div class="form-hint">Your contact details (name, email) will be securely shared with the owner.</div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Enquiry</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    initListingGallery();
    initImageUploadPreview('editPropertyImagesInput', 'editSelectedImagesPreviewGrid', 'editImageValidationError');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
