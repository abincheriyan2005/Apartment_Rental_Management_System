<?php
/**
 * Application Entry Point
 * Apartment Rental Management System (ARMS)
 */

require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    header("Location: dashboard.php");
} else {
    header("Location: login.php");
}
exit;
