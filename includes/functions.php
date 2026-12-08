<?php
/**
 * Shared Helper Functions & Security Utilities
 * Apartment Rental Management System (ARMS)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Sanitize string for HTML output (prevents XSS)
 */
function e(?string $string): string {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Generate or retrieve CSRF token
 */
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify submitted CSRF token
 */
function verifyCsrfToken(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Set flash alert message
 */
function setFlash(string $type, string $message): void {
    $_SESSION['flash_' . $type] = $message;
}

/**
 * Format currency in Indian Rupees (₹)
 */
function formatCurrency($amount): string {
    return '₹' . number_format((float)$amount, 2);
}

/**
 * Format datetime into user-friendly format
 */
function formatDate(?string $timestamp, string $format = 'd M Y, h:i A'): string {
    if (empty($timestamp)) {
        return '-';
    }
    $time = strtotime($timestamp);
    return $time ? date($format, $time) : $timestamp;
}

/**
 * Return styled badge HTML based on entity status
 */
function getStatusBadge(string $status): string {
    $statusUpper = strtoupper(trim($status));
    $classes = [
        'AVAILABLE'         => 'badge-success',
        'ACTIVE'            => 'badge-success',
        'CONFIRMED'         => 'badge-success',
        'VERIFIED'          => 'badge-success',
        'ACCEPTED'          => 'badge-info',
        'RESERVED'          => 'badge-warning',
        'PENDING'           => 'badge-warning',
        'PENDING_PAYMENT'   => 'badge-warning',
        'PAYMENT_SUBMITTED' => 'badge-info',
        'RENTED'            => 'badge-secondary',
        'CLOSED'            => 'badge-secondary',
        'INACTIVE'          => 'badge-secondary',
        'REJECTED'          => 'badge-danger',
        'CANCELLED'         => 'badge-danger'
    ];

    $class = $classes[$statusUpper] ?? 'badge-secondary';
    $label = str_replace('_', ' ', $statusUpper);
    return '<span class="status-badge ' . $class . '">' . htmlspecialchars($label) . '</span>';
}

/**
 * Safe Image Display with elegant fallback placeholder
 */
function getPropertyImageUrl(?string $imagePath): string {
    if (!empty($imagePath)) {
        // If imagePath is a valid local file or URL
        if (file_exists(__DIR__ . '/../' . ltrim($imagePath, '/\\'))) {
            return htmlspecialchars($imagePath);
        }
        if (filter_var($imagePath, FILTER_VALIDATE_URL)) {
            return htmlspecialchars($imagePath);
        }
    }
    // Return SVG apartment vector placeholder
    return 'assets/images/apartment_placeholder.svg';
}

/**
 * Retrieve all images for a given property
 */
function getPropertyImages(int $propertyId, PDO $pdo): array {
    $stmt = $pdo->prepare("SELECT image_id, property_id, image_path, uploaded_at FROM property_image WHERE property_id = ? ORDER BY image_id ASC");
    $stmt->execute([$propertyId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Server-side validated upload of property images
 * 
 * @param array $files The $_FILES['property_images'] array
 * @param int $propertyId The target property_id
 * @param PDO $pdo PDO connection
 * @param int $maxAllowed Max images per property (default 10)
 * @return array ['success' => bool, 'count' => int, 'errors' => array]
 */
function validateAndUploadPropertyImages(array $files, int $propertyId, PDO $pdo, int $maxAllowed = 10): array {
    $result = ['success' => true, 'count' => 0, 'errors' => []];

    if (empty($files) || !isset($files['name'])) {
        return $result;
    }

    // Normalize $_FILES array if multiple files uploaded
    $fileList = [];
    if (is_array($files['name'])) {
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $fileList[] = [
                'name'     => $files['name'][$i],
                'type'     => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error'    => $files['error'][$i],
                'size'     => $files['size'][$i],
            ];
        }
    } else {
        if ($files['error'] !== UPLOAD_ERR_NO_FILE) {
            $fileList[] = $files;
        }
    }

    if (empty($fileList)) {
        return $result;
    }

    // Check existing count
    $existingCountStmt = $pdo->prepare("SELECT COUNT(*) FROM property_image WHERE property_id = ?");
    $existingCountStmt->execute([$propertyId]);
    $currentCount = (int)$existingCountStmt->fetchColumn();

    if ($currentCount + count($fileList) > $maxAllowed) {
        $result['success'] = false;
        $result['errors'][] = "Cannot upload " . count($fileList) . " photo(s). Maximum allowed is $maxAllowed photos per apartment (currently has $currentCount).";
        return $result;
    }

    $allowedMimes = [
        'image/jpeg'  => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png'   => 'png',
        'image/webp'  => 'webp',
    ];
    $maxFileSize = 5 * 1024 * 1024; // 5 MB

    $uploadDir = __DIR__ . '/../uploads/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($fileList as $file) {
        $originalName = htmlspecialchars(basename($file['name']));

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $result['errors'][] = "Error uploading file '$originalName' (code: {$file['error']}).";
            continue;
        }

        if ($file['size'] > $maxFileSize) {
            $result['errors'][] = "File '$originalName' exceeds the 5 MB file size limit (" . round($file['size'] / 1024 / 1024, 2) . " MB).";
            continue;
        }

        // Verify actual MIME type
        $mime = $finfo->file($file['tmp_name']);
        if (!isset($allowedMimes[$mime])) {
            $result['errors'][] = "File '$originalName' has an invalid format ($mime). Only JPEG, PNG, and WebP images are allowed.";
            continue;
        }

        $ext = $allowedMimes[$mime];
        $uniqueName = 'prop_' . $propertyId . '_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
        $destPath = $uploadDir . $uniqueName;

        if (move_uploaded_file($file['tmp_name'], $destPath)) {
            $relativePath = 'uploads/' . $uniqueName;
            try {
                $stmt = $pdo->prepare("INSERT INTO property_image (property_id, image_path, uploaded_at) VALUES (?, ?, NOW())");
                $stmt->execute([$propertyId, $relativePath]);
                $result['count']++;
            } catch (Exception $e) {
                if (file_exists($destPath)) {
                    @unlink($destPath);
                }
                $result['errors'][] = "Database error saving image record for '$originalName': " . $e->getMessage();
            }
        } else {
            $result['errors'][] = "Failed to move uploaded file '$originalName' to destination.";
        }
    }

    if (!empty($result['errors'])) {
        $result['success'] = ($result['count'] > 0);
    }

    return $result;
}

/**
 * Delete a property image safely with ownership verification
 */
function deletePropertyImage(int $imageId, int $ownerUserId, PDO $pdo): array {
    $stmt = $pdo->prepare("
        SELECT pi.image_id, pi.image_path, p.owner_id
        FROM property_image pi
        INNER JOIN property p ON pi.property_id = p.property_id
        WHERE pi.image_id = ?
    ");
    $stmt->execute([$imageId]);
    $img = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$img) {
        return ['success' => false, 'error' => "Image not found."];
    }

    if ($img['owner_id'] != $ownerUserId) {
        return ['success' => false, 'error' => "Access denied. You do not own the property associated with this image."];
    }

    try {
        $delStmt = $pdo->prepare("DELETE FROM property_image WHERE image_id = ?");
        $delStmt->execute([$imageId]);

        $filePath = __DIR__ . '/../' . ltrim($img['image_path'], '/\\');
        $realUploads = realpath(__DIR__ . '/../uploads');
        $realFile = realpath($filePath);

        if ($realFile && $realUploads && strpos($realFile, $realUploads) === 0 && file_exists($realFile)) {
            @unlink($realFile);
        }

        return ['success' => true, 'message' => "Photo removed successfully."];
    } catch (Exception $e) {
        return ['success' => false, 'error' => "Failed to delete photo: " . $e->getMessage()];
    }
}

/**
 * Inspect whether a listing can be safely deleted or if it has dependent records.
 */
function canDeleteListing(int $listingId, int $ownerUserId, PDO $pdo): array {
    $stmt = $pdo->prepare("
        SELECT l.listing_id, l.property_id, l.status, p.flat_number, p.owner_id
        FROM listing l
        INNER JOIN property p ON l.property_id = p.property_id
        WHERE l.listing_id = ?
    ");
    $stmt->execute([$listingId]);
    $listing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$listing) {
        return ['allowed' => false, 'error' => "Listing #$listingId does not exist."];
    }

    if ($listing['owner_id'] != $ownerUserId) {
        return ['allowed' => false, 'error' => "Access denied. You are not authorized to manage or delete this listing."];
    }

    // Check dependent enquiry, booking, payment records
    $enqStmt = $pdo->prepare("SELECT COUNT(*) FROM enquiry WHERE listing_id = ?");
    $enqStmt->execute([$listingId]);
    $enquiryCount = (int)$enqStmt->fetchColumn();

    $bookStmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM booking b 
        INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id 
        WHERE e.listing_id = ?
    ");
    $bookStmt->execute([$listingId]);
    $bookingCount = (int)$bookStmt->fetchColumn();

    $payStmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM payment pay 
        INNER JOIN booking b ON pay.booking_id = b.booking_id 
        INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id 
        WHERE e.listing_id = ?
    ");
    $payStmt->execute([$listingId]);
    $paymentCount = (int)$payStmt->fetchColumn();

    if ($enquiryCount > 0 || $bookingCount > 0 || $paymentCount > 0) {
        $details = [];
        if ($enquiryCount > 0) $details[] = "$enquiryCount tenant enquiry record(s)";
        if ($bookingCount > 0) $details[] = "$bookingCount booking record(s)";
        if ($paymentCount > 0) $details[] = "$paymentCount payment record(s)";
        $detailStr = implode(', ', $details);

        return [
            'allowed' => false,
            'listing' => $listing,
            'enquiries' => $enquiryCount,
            'bookings' => $bookingCount,
            'payments' => $paymentCount,
            'error' => "Cannot delete Listing #$listingId for Flat {$listing['flat_number']}: It is linked to $detailStr. Academic database integrity requires these historical records to be preserved. You can mark this listing as 'CLOSED' (Deactivated) instead."
        ];
    }

    return [
        'allowed' => true,
        'listing' => $listing
    ];
}

/**
 * Safely delete a listing with ownership verification and transaction handling.
 */
function deleteListingSafely(int $listingId, int $ownerUserId, PDO $pdo): array {
    $check = canDeleteListing($listingId, $ownerUserId, $pdo);
    if (!$check['allowed']) {
        return ['success' => false, 'error' => $check['error']];
    }

    try {
        $pdo->beginTransaction();
        $delStmt = $pdo->prepare("DELETE FROM listing WHERE listing_id = ?");
        $delStmt->execute([$listingId]);
        $pdo->commit();

        return [
            'success' => true, 
            'message' => "Listing #$listingId for Flat {$check['listing']['flat_number']} has been successfully deleted."
        ];
    } catch (Exception $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => "Database error while deleting listing: " . $e->getMessage()];
    }
}

/**
 * Deactivate / close a listing as a safe alternative to deletion.
 */
function deactivateListingSafely(int $listingId, int $ownerUserId, PDO $pdo): array {
    $stmt = $pdo->prepare("
        SELECT l.listing_id, p.flat_number, p.owner_id, l.status
        FROM listing l
        INNER JOIN property p ON l.property_id = p.property_id
        WHERE l.listing_id = ?
    ");
    $stmt->execute([$listingId]);
    $listing = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$listing) {
        return ['success' => false, 'error' => "Listing #$listingId does not exist."];
    }

    if ($listing['owner_id'] != $ownerUserId) {
        return ['success' => false, 'error' => "Access denied. You are not authorized to modify this listing."];
    }

    try {
        $updateStmt = $pdo->prepare("UPDATE listing SET status = 'CLOSED' WHERE listing_id = ?");
        $updateStmt->execute([$listingId]);

        return [
            'success' => true, 
            'message' => "Listing #$listingId for Flat {$listing['flat_number']} is now marked as CLOSED (Deactivated)."
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => "Database error while deactivating listing: " . $e->getMessage()];
    }
}

/**
 * Inspect whether a property can be safely deleted or if it has dependent records.
 */
function canDeleteProperty(int $propertyId, int $ownerUserId, PDO $pdo): array {
    $stmt = $pdo->prepare("
        SELECT property_id, flat_number, owner_id, status
        FROM property
        WHERE property_id = ?
    ");
    $stmt->execute([$propertyId]);
    $prop = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$prop) {
        return ['allowed' => false, 'error' => "Property not found."];
    }

    if ($prop['owner_id'] != $ownerUserId) {
        return ['allowed' => false, 'error' => "Access denied. You are not authorized to delete this property."];
    }

    // Check if property has a listing
    $listStmt = $pdo->prepare("SELECT listing_id, status FROM listing WHERE property_id = ?");
    $listStmt->execute([$propertyId]);
    $listing = $listStmt->fetch(PDO::FETCH_ASSOC);

    if ($listing) {
        $listingId = (int)$listing['listing_id'];

        // Check if listing has enquiries, bookings, or payments
        $enqStmt = $pdo->prepare("SELECT COUNT(*) FROM enquiry WHERE listing_id = ?");
        $enqStmt->execute([$listingId]);
        $enquiryCount = (int)$enqStmt->fetchColumn();

        $bookStmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM booking b 
            INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id 
            WHERE e.listing_id = ?
        ");
        $bookStmt->execute([$listingId]);
        $bookingCount = (int)$bookStmt->fetchColumn();

        $payStmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM payment pay 
            INNER JOIN booking b ON pay.booking_id = b.booking_id 
            INNER JOIN enquiry e ON b.enquiry_id = e.enquiry_id 
            WHERE e.listing_id = ?
        ");
        $payStmt->execute([$listingId]);
        $paymentCount = (int)$payStmt->fetchColumn();

        if ($enquiryCount > 0 || $bookingCount > 0 || $paymentCount > 0) {
            $details = [];
            if ($enquiryCount > 0) $details[] = "$enquiryCount enquiry record(s)";
            if ($bookingCount > 0) $details[] = "$bookingCount booking record(s)";
            if ($paymentCount > 0) $details[] = "$paymentCount payment record(s)";
            $detailStr = implode(', ', $details);

            return [
                'allowed' => false,
                'property' => $prop,
                'has_listing' => true,
                'listing_id' => $listingId,
                'error' => "Cannot delete property 'Flat {$prop['flat_number']}': It is linked to Listing #$listingId with $detailStr. Academic database integrity requires these historical records to be preserved."
            ];
        }

        // Listing exists but has 0 enquiries/bookings/payments: safe to delete listing + property
        return [
            'allowed' => true,
            'property' => $prop,
            'has_listing' => true,
            'listing_id' => $listingId
        ];
    }

    // No listing exists: safe to delete property
    return [
        'allowed' => true,
        'property' => $prop,
        'has_listing' => false,
        'listing_id' => null
    ];
}

/**
 * Safely delete a property and associated childless listing and images.
 * Image files are unlinked only after the database transaction successfully commits.
 */
function deletePropertySafely(int $propertyId, int $ownerUserId, PDO $pdo): array {
    $check = canDeleteProperty($propertyId, $ownerUserId, $pdo);
    if (!$check['allowed']) {
        return ['success' => false, 'error' => $check['error']];
    }

    // Collect image paths BEFORE deleting database rows
    $imgStmt = $pdo->prepare("SELECT image_path FROM property_image WHERE property_id = ?");
    $imgStmt->execute([$propertyId]);
    $imagePaths = $imgStmt->fetchAll(PDO::FETCH_COLUMN);

    try {
        $pdo->beginTransaction();

        // 1. Delete childless listing if present
        if (!empty($check['has_listing']) && !empty($check['listing_id'])) {
            $delList = $pdo->prepare("DELETE FROM listing WHERE listing_id = ?");
            $delList->execute([$check['listing_id']]);
        }

        // 2. Delete property record (MySQL CASCADE will delete property_image records)
        $delProp = $pdo->prepare("DELETE FROM property WHERE property_id = ?");
        $delProp->execute([$propertyId]);

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        return ['success' => false, 'error' => "Database error while deleting property: " . $e->getMessage()];
    }

    // 3. Clean up physical image files ONLY after successful DB commit
    $realUploads = realpath(__DIR__ . '/../uploads');
    foreach ($imagePaths as $path) {
        // Ensure no other property row references this exact file
        $checkShare = $pdo->prepare("SELECT COUNT(*) FROM property_image WHERE image_path = ?");
        $checkShare->execute([$path]);
        if ((int)$checkShare->fetchColumn() === 0) {
            $fullFilePath = __DIR__ . '/../' . ltrim($path, '/\\');
            $realFile = realpath($fullFilePath);
            if ($realFile && $realUploads && strpos($realFile, $realUploads) === 0 && file_exists($realFile)) {
                @unlink($realFile);
            }
        }
    }

    return [
        'success' => true,
        'message' => "Property 'Flat {$check['property']['flat_number']}' and its associated records have been successfully deleted."
    ];
}


