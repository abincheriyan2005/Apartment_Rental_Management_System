<?php
/**
 * ADBMS SQL Demonstration Console
 * This page has been removed from user-facing navigation.
 * SQL demonstrations and queries are archived in database/sql_query_catalog.sql.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
requireLogin();

setFlash('error', "The requested page is no longer available.");
header("Location: dashboard.php");
exit;
