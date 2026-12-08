<?php
/**
 * Global Header Component
 * Apartment Rental Management System (ARMS)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$currentUser = getCurrentUser();
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' | ARMS' : 'Apartment Rental Management System' ?></title>
    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Main Stylesheet -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-container">
    <!-- Sidebar Navigation -->
    <?php include __DIR__ . '/sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="main-wrapper">
        <!-- Top Navigation Bar -->
        <header class="topbar">
            <div class="topbar-left">
                <button id="sidebarToggle" class="sidebar-toggle-btn" aria-label="Toggle Navigation">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <div class="page-header-info">
                    <h1 class="page-title"><?= isset($pageTitle) ? e($pageTitle) : 'Dashboard' ?></h1>
                </div>
            </div>

            <div class="topbar-right">
                <?php if ($currentUser): ?>
                    <!-- User Profile & Logout -->
                    <div class="user-profile-badge">
                        <div class="user-avatar"><?= strtoupper(substr($currentUser['name'], 0, 1)) ?></div>
                        <div class="user-meta">
                            <span class="user-name"><?= e($currentUser['name']) ?></span>
                            <span class="user-role-label <?= strtolower($currentUser['role']) ?>"><?= e($currentUser['role']) ?></span>
                        </div>
                        <a href="logout.php" class="btn btn-sm btn-logout" title="Log Out">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                <polyline points="16 17 21 12 16 7"></polyline>
                                <line x1="21" y1="12" x2="9" y2="12"></line>
                            </svg>
                        </a>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary btn-sm">Log In</a>
                <?php endif; ?>
            </div>
        </header>

        <!-- Flash Message Alerts -->
        <div class="content-container">
            <?php if (!empty($_SESSION['flash_success'])): ?>
                <div class="alert alert-success">
                    <span class="alert-icon">✓</span>
                    <span class="alert-text"><?= e($_SESSION['flash_success']) ?></span>
                    <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
                </div>
                <?php unset($_SESSION['flash_success']); ?>
            <?php endif; ?>

            <?php if (!empty($_SESSION['flash_error'])): ?>
                <div class="alert alert-danger">
                    <span class="alert-icon">⚠</span>
                    <span class="alert-text"><?= e($_SESSION['flash_error']) ?></span>
                    <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
                </div>
                <?php unset($_SESSION['flash_error']); ?>
            <?php endif; ?>

            <?php if (!empty($_SESSION['flash_info'])): ?>
                <div class="alert alert-info">
                    <span class="alert-icon">ℹ</span>
                    <span class="alert-text"><?= e($_SESSION['flash_info']) ?></span>
                    <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
                </div>
                <?php unset($_SESSION['flash_info']); ?>
            <?php endif; ?>
