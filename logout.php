<?php
/**
 * Logout Handler
 * Apartment Rental Management System (ARMS)
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

logoutUser();
setFlash('info', "You have been logged out safely.");
header("Location: login.php");
exit;
