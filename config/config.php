<?php
/**
 * BookInn configuration
 * Laragon defaults: MySQL on 127.0.0.1:3306, user "root", empty password.
 */
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'bookinn');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_NAME', 'BookInn');
define('APP_FULL_NAME', 'Employee Holiday Accommodation Booking & Management System');
define('APP_TZ', 'Asia/Kuala_Lumpur');

// Base URL path of the app, e.g. '/bookinn' when opened as http://localhost/bookinn
// Leave as null to detect automatically (works for http://localhost/bookinn and http://bookinn.test).
define('BASE_URL', null);

// Shows the demo accounts box on the login page. Set to false for production.
define('DEMO_MODE', true);

// Email notifications. Every email is always written to the email_log table.
// Set to true to also send through PHP mail() (Laragon: Menu > Preferences > Mail Sender).
define('MAIL_ENABLED', false);
define('MAIL_FROM', 'no-reply@bookinn.test');
