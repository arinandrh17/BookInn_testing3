<?php
require_once __DIR__ . '/../config/config.php';
date_default_timezone_set(APP_TZ);
ini_set('display_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_name('BookInnSESSID');
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/booking_rules.php';

// Lightweight "cron": expire unpaid bookings, complete past stays, send reminders.
run_scheduler();
