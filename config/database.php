<?php
/**
 * Database Configuration & Connection Handler
 * Apartment Rental Management System (ARMS) - ADBMS Project
 * 
 * Uses PHP PDO with prepared statements and exception error handling.
 */

// Database credentials
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'apartment_rental_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'root123');

/**
 * Returns an active PDO database connection.
 * Attempts configured password first, with automatic fallback for standard XAMPP setup (empty password).
 * 
 * @return PDO
 * @throws PDOException
 */
function getDBConnection(): PDO {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
    ];

    try {
        // Attempt with configured credentials
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        // If password failed and configured password was not empty, try standard XAMPP default (empty password)
        if (DB_PASS !== '') {
            try {
                $pdo = new PDO($dsn, DB_USER, '', $options);
                return $pdo;
            } catch (PDOException $fallbackException) {
                // Ignore and throw original error below
            }
        }

        // Return user-friendly error without leaking sensitive credentials to client
        error_log("Database connection error: " . $e->getMessage());
        throw new PDOException("Could not connect to database 'apartment_rental_db'. Please ensure MySQL is running on port " . DB_PORT . ".");
    }
}
