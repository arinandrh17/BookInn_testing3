-- =====================================================================
-- BookInn - Employee Holiday Accommodation Booking & Management System
-- Database schema + mock data (MySQL 5.7+/8.x, MariaDB 10.3+)
-- Import in phpMyAdmin (Import tab) or: mysql -u root < bookinn.sql
-- All mock dates are relative to the date you import this file.
-- Demo password for every account: password123
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+08:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP DATABASE IF EXISTS bookinn;
CREATE DATABASE bookinn CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bookinn;

-- ---------------------------------------------------------------------
-- Roles & permissions
-- ---------------------------------------------------------------------
CREATE TABLE roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(60) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  module VARCHAR(40) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id INT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Users
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_no VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL,
  status ENUM('active','deactivated') NOT NULL DEFAULT 'active',
  remember_token VARCHAR(255) NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  FOREIGN KEY (role_id) REFERENCES roles(id),
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Accommodations & availability
-- ---------------------------------------------------------------------
CREATE TABLE accommodations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  location VARCHAR(80) NOT NULL,
  type ENUM('Apartment','Serviced apartment','Landed','Staff quarters') NOT NULL,
  address VARCHAR(255) NULL,
  capacity INT NOT NULL DEFAULT 4,
  bedrooms INT NOT NULL DEFAULT 2,
  price_per_night DECIMAL(10,2) NOT NULL DEFAULT 0,
  access_cards INT NOT NULL DEFAULT 2,
  facilities VARCHAR(255) NULL,
  description TEXT NULL,
  status ENUM('active','maintenance','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE accommodation_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  accommodation_id INT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL,
  caption VARCHAR(120) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (accommodation_id) REFERENCES accommodations(id) ON DELETE CASCADE,
  INDEX (accommodation_id, sort_order)
) ENGINE=InnoDB;

CREATE TABLE blocked_dates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  accommodation_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,            -- inclusive
  reason VARCHAR(255) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (accommodation_id) REFERENCES accommodations(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX (accommodation_id, start_date, end_date)
) ENGINE=InnoDB;

-- Temporary hold while a staff member is submitting a booking (step 1 -> 2)
CREATE TABLE date_locks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  accommodation_id INT UNSIGNED NOT NULL,
  check_in DATE NOT NULL,
  check_out DATE NOT NULL,           -- exclusive (departure day)
  guests INT NOT NULL DEFAULT 1,
  booking_id INT UNSIGNED NULL,      -- set when the lock is for modifying a booking
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (accommodation_id) REFERENCES accommodations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Terms, disclaimers, guidelines, FAQ
-- ---------------------------------------------------------------------
CREATE TABLE terms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category ENUM('terms','access_card','payment','guideline') NOT NULL DEFAULT 'terms',
  title VARCHAR(160) NOT NULL,
  content TEXT NOT NULL,
  version VARCHAR(10) NOT NULL DEFAULT '1.0',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  requires_acceptance TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE faqs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Bookings & payments
-- ---------------------------------------------------------------------
CREATE TABLE bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_no VARCHAR(20) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  accommodation_id INT UNSIGNED NOT NULL,
  check_in DATE NOT NULL,
  check_out DATE NOT NULL,           -- exclusive (departure day)
  nights INT NOT NULL,
  guests INT NOT NULL DEFAULT 1,
  total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('pending_payment','confirmed','completed','cancelled_staff','cancelled_admin','expired') NOT NULL DEFAULT 'pending_payment',
  payment_due_at DATETIME NULL,
  terms_version VARCHAR(10) NULL,
  terms_accepted_at DATETIME NULL,
  cancel_reason VARCHAR(255) NULL,
  cancelled_by INT UNSIGNED NULL,
  cancelled_at DATETIME NULL,
  refund_status ENUM('none','not_refunded','refunded') NOT NULL DEFAULT 'none',
  modified_count INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (accommodation_id) REFERENCES accommodations(id),
  FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX (accommodation_id, check_in, check_out),
  INDEX (user_id, check_in),
  INDEX (status)
) ENGINE=InnoDB;

CREATE TABLE booking_changes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  changed_by INT UNSIGNED NULL,
  old_accommodation_id INT UNSIGNED NULL,
  new_accommodation_id INT UNSIGNED NULL,
  old_check_in DATE NULL, old_check_out DATE NULL,
  new_check_in DATE NULL, new_check_out DATE NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  reference VARCHAR(30) NOT NULL UNIQUE,
  amount DECIMAL(10,2) NOT NULL,
  method VARCHAR(40) NOT NULL,
  provider VARCHAR(60) NULL,
  status ENUM('paid','refunded','failed') NOT NULL DEFAULT 'paid',
  paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  refunded_at DATETIME NULL,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Complaints
-- ---------------------------------------------------------------------
CREATE TABLE complaints (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  complaint_no VARCHAR(20) NOT NULL UNIQUE,
  booking_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  category ENUM('Facilities / repairs','Cleanliness','Access card','Billing','Noise','Other') NOT NULL DEFAULT 'Other',
  subject VARCHAR(160) NOT NULL,
  status ENUM('open','in_review','resolved','closed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  resolved_at DATETIME NULL,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE complaint_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  complaint_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  message TEXT NOT NULL,
  status_change VARCHAR(60) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Blacklist
-- ---------------------------------------------------------------------
CREATE TABLE blacklist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  reason_type ENUM('No-show','Property damage','Policy violation','Payment issue','Other') NOT NULL DEFAULT 'Other',
  until_date DATE NULL,              -- NULL = indefinite
  added_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  removed_at DATETIME NULL,
  removed_by INT UNSIGNED NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (removed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Notifications, email log, audit trail, settings
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(160) NOT NULL,
  message VARCHAR(500) NOT NULL,
  link VARCHAR(255) NULL,
  booking_id INT UNSIGNED NULL,
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX (user_id, is_read),
  INDEX (booking_id, type)
) ENGINE=InnoDB;

CREATE TABLE password_reset_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  status ENUM('pending','done','dismissed') NOT NULL DEFAULT 'pending',
  ip_address VARCHAR(45) NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  handled_by INT UNSIGNED NULL,
  handled_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX (status)
) ENGINE=InnoDB;

CREATE TABLE email_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  to_email VARCHAR(160) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  body TEXT NOT NULL,
  status ENUM('sent','logged','failed') NOT NULL DEFAULT 'logged',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(60) NULL,
  entity_ref VARCHAR(60) NULL,
  details VARCHAR(500) NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX (created_at)
) ENGINE=InnoDB;

CREATE TABLE settings (
  setting_key VARCHAR(60) PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

INSERT INTO roles (id, code, name) VALUES
(1, 'staff', 'Staff'),
(2, 'admin', 'Admin'),
(3, 'super_admin', 'Super admin');

INSERT INTO permissions (id, code, name, module, sort_order) VALUES
(1, 'calendar.view', 'View availability calendar', 'Staff', 1),
(2, 'booking.create', 'Create & modify own bookings', 'Staff', 2),
(3, 'booking.view_own', 'View own bookings', 'Staff', 3),
(4, 'payment.create', 'Make payments & download receipts', 'Staff', 4),
(5, 'complaint.create', 'Submit & update own complaints', 'Staff', 5),
(6, 'notification.view', 'Receive in-web notifications', 'Staff', 6),
(7, 'help.view', 'View help center & guidelines', 'Staff', 7),
(8, 'dashboard.view', 'View admin dashboard', 'Admin', 8),
(9, 'booking.view_all', 'View all bookings', 'Admin', 9),
(10, 'booking.cancel_admin', 'Cancel bookings (with refund)', 'Admin', 10),
(11, 'accommodation.manage', 'Manage accommodations', 'Admin', 11),
(12, 'availability.manage', 'Manage calendar / block dates', 'Admin', 12),
(13, 'complaint.manage', 'Respond to complaints & update status', 'Admin', 13),
(14, 'blacklist.manage', 'Manage blacklist', 'Admin', 14),
(15, 'terms.manage', 'Manage terms, disclaimers & guidelines', 'Admin', 15),
(16, 'report.view', 'View reports & summary', 'Reporting', 16),
(17, 'report.export', 'Export reports (Excel / PDF)', 'Reporting', 17),
(18, 'user.manage', 'Manage user accounts', 'Super admin', 18),
(19, 'permission.manage', 'Manage role permissions', 'Super admin', 19),
(20, 'audit.view', 'View audit trail', 'Super admin', 20);

INSERT INTO role_permissions (role_id, permission_id) VALUES
(2, 6),
(3, 6),
(1, 1),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 6),
(1, 7),
(2, 8),
(2, 9),
(2, 10),
(2, 11),
(2, 12),
(2, 13),
(2, 14),
(2, 15),
(2, 16),
(3, 16),
(2, 17),
(3, 17),
(3, 18),
(3, 19),
(3, 20);

INSERT INTO departments (id, name) VALUES
(1, 'Finance'),
(2, 'IT'),
(3, 'Operations'),
(4, 'Human Resources'),
(5, 'Engineering'),
(6, 'Marketing'),
(7, 'Sales'),
(8, 'Legal');

INSERT INTO users (id, staff_no, name, email, phone, password_hash, role_id, department_id, status, last_login_at, created_at) VALUES
(1, 'SA0001', 'Mohd Irfan', 'irfan@company.com', '+60 12-754 2824', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 3, 2, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:47:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 900 DAY), '10:00:00')),
(2, 'SA0002', 'Nadia Kamal', 'nadia@company.com', '+60 12-381 5012', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 3, 2, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:08:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 700 DAY), '10:00:00')),
(3, 'A00012', 'Farid Hassan', 'farid@company.com', '+60 12-854 2679', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 2, 3, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '09:47:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 800 DAY), '10:00:00')),
(4, 'A00015', 'Grace Lee', 'grace@company.com', '+60 12-658 2424', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 2, 4, 'deactivated', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 800 DAY), '10:00:00')),
(5, 'A00018', 'Hafiz Ismail', 'hafiz@company.com', '+60 12-704 7912', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 2, 3, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:01:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 400 DAY), '10:00:00')),
(6, 'S10234', 'Nur Aisyah', 'aisyah@company.com', '+60 12-195 4582', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 1, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:32:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(7, 'S10301', 'Lim Wei Jie', 'weijie@company.com', '+60 12-716 1434', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 2, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '09:12:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(8, 'S10288', 'Ravi Kumar', 'ravi@company.com', '+60 12-833 9928', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 3, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '09:14:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(9, 'S10412', 'Tan Mei Ling', 'meiling@company.com', '+60 12-559 5557', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 4, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:48:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(10, 'S10155', 'Ahmad Zaki', 'zaki@company.com', '+60 12-925 3615', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 5, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '09:27:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(11, 'S10511', 'Siti Hajar', 'hajar@company.com', '+60 12-448 5552', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 6, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:13:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(12, 'S10988', 'Daniel Ong', 'daniel@company.com', '+60 12-881 6514', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 7, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:05:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(13, 'S10640', 'Kevin Raj', 'kevin@company.com', '+60 12-489 2584', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 3, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '09:54:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(14, 'S10377', 'Chong Kai Wen', 'kaiwen@company.com', '+60 12-452 5333', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 2, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:46:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 600 DAY), '10:00:00')),
(15, 'S10702', 'Priya Nair', 'priya@company.com', '+60 12-570 9785', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 8, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:59:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 500 DAY), '10:00:00')),
(16, 'S10719', 'Amirul Hakim', 'amirul@company.com', '+60 12-487 2291', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 5, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '09:18:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 500 DAY), '10:00:00')),
(17, 'S10733', 'Wong Li Ying', 'liying@company.com', '+60 12-949 6925', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 1, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '09:12:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 450 DAY), '10:00:00')),
(18, 'S10745', 'Faizal Rahim', 'faizal@company.com', '+60 12-821 2139', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 7, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:42:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 450 DAY), '10:00:00')),
(19, 'S10760', 'Jessica Tan', 'jessica@company.com', '+60 12-333 5741', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 4, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:54:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 400 DAY), '10:00:00')),
(20, 'S10781', 'Muthu Selvam', 'muthu@company.com', '+60 12-338 2654', '$2y$10$3FfreOMrTtow.I799TwHbuIb9NEBuGes8x0fYTJ77MARgKQliW6aS', 1, 3, 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '09:17:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 380 DAY), '10:00:00'));

INSERT INTO accommodations (id, code, name, location, type, address, capacity, bedrooms, price_per_night, access_cards, facilities, description, status, created_at) VALUES
(1, 'ACC-001', 'Sunrise Apt 3A', 'Penang', 'Apartment', 'Lot 3A, Sunrise Residences, Jalan Tanjung Bungah, 11200 Penang', 6, 3, 180.00, 3, 'Wi-Fi, Pool, Parking, Kitchen, Washer', 'Sea-facing three-bedroom apartment a short walk from Tanjung Bungah beach.', 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00')),
(2, 'ACC-002', 'Hilltop Bungalow', 'Cameron Highlands', 'Landed', '12 Jalan Bukit Hijau, Tanah Rata, 39000 Cameron Highlands, Pahang', 10, 5, 420.00, 4, 'Wi-Fi, Fireplace, Garden, BBQ, Parking', 'Five-bedroom bungalow surrounded by tea plantations. Ideal for families and team retreats.', 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00')),
(3, 'ACC-003', 'Harbour View 12-05', 'Melaka', 'Serviced apartment', 'Unit 12-05, Harbour View Suites, Jalan Merdeka, 75000 Melaka', 4, 2, 220.00, 2, 'Wi-Fi, Gym, Pool, Housekeeping', 'Serviced two-bedroom suite overlooking the Straits of Melaka, close to Jonker Street.', 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00')),
(4, 'ACC-004', 'Bayview Apt 7', 'Langkawi', 'Apartment', 'Apt 7, Bayview Court, Jalan Pantai Cenang, 07000 Langkawi, Kedah', 4, 2, 200.00, 2, 'Wi-Fi, Pool, Kitchen, Parking', 'Cosy two-bedroom apartment five minutes from Pantai Cenang.', 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00')),
(5, 'ACC-005', 'Staff Quarters B2', 'Kuantan', 'Staff quarters', 'Block B2, Company Staff Quarters, Jalan Teluk Cempedak, 25050 Kuantan, Pahang', 6, 3, 90.00, 3, 'Wi-Fi, Parking, Kitchen', 'Company-owned quarters near Teluk Cempedak beach. Basic but spacious.', 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00')),
(6, 'ACC-006', 'Seaview Quarters C1', 'Langkawi', 'Staff quarters', 'Block C1, Seaview Staff Village, Kuah, 07000 Langkawi, Kedah', 4, 2, 95.00, 2, 'Wi-Fi, Parking', 'Budget-friendly staff quarters in Kuah town, near the jetty.', 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00')),
(7, 'ACC-007', 'Highland Residence 5-2', 'Bentong', 'Serviced apartment', 'Unit 5-2, Highland Residence, Genting Permai, 28750 Bentong, Pahang', 5, 2, 240.00, 2, 'Wi-Fi, Heated pool, Gym, Housekeeping', 'Cool-climate serviced apartment with mountain views, 10 minutes from Genting.', 'active', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00')),
(8, 'ACC-008', 'Riverside Terrace 18', 'Kuching', 'Landed', '18 Lorong Sungai Sarawak 3, 93100 Kuching, Sarawak', 8, 4, 260.00, 3, 'Wi-Fi, Garden, Parking, Kitchen', 'Four-bedroom terrace house near the Kuching Waterfront. Currently under renovation.', 'maintenance', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 720 DAY), '10:00:00'));

INSERT INTO blocked_dates (accommodation_id, start_date, end_date, reason, created_by, created_at) VALUES
(2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'Maintenance: plumbing', 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '11:00:00')),
(4, DATE_ADD(CURDATE(), INTERVAL 28 DAY), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Deep cleaning', 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '11:00:00')),
(5, DATE_ADD(CURDATE(), INTERVAL 25 DAY), DATE_ADD(CURDATE(), INTERVAL 28 DAY), 'Repainting', 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '11:00:00')),
(8, DATE_ADD(CURDATE(), INTERVAL -20 DAY), DATE_ADD(CURDATE(), INTERVAL 60 DAY), 'Renovation works', 5, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 25 DAY), '11:00:00'));

INSERT INTO bookings (id, booking_no, user_id, accommodation_id, check_in, check_out, nights, guests, total_amount, status, payment_due_at, terms_version, terms_accepted_at, cancel_reason, cancelled_by, cancelled_at, refund_status, created_at) VALUES
(1, 'BK-20415', 9, 7, DATE_ADD(CURDATE(), INTERVAL -334 DAY), DATE_ADD(CURDATE(), INTERVAL -331 DAY), 3, 2, 720.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 529380 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 529380 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 529380 MINUTE)),
(2, 'BK-20420', 14, 5, DATE_ADD(CURDATE(), INTERVAL -340 DAY), DATE_ADD(CURDATE(), INTERVAL -337 DAY), 3, 3, 270.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 517860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 517860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 517860 MINUTE)),
(3, 'BK-20422', 14, 2, DATE_ADD(CURDATE(), INTERVAL -331 DAY), DATE_ADD(CURDATE(), INTERVAL -328 DAY), 3, 5, 1260.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 491940 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 491940 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 491940 MINUTE)),
(4, 'BK-20426', 20, 4, DATE_ADD(CURDATE(), INTERVAL -332 DAY), DATE_ADD(CURDATE(), INTERVAL -330 DAY), 2, 2, 400.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 489060 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 489060 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 489060 MINUTE)),
(5, 'BK-20431', 7, 6, DATE_ADD(CURDATE(), INTERVAL -299 DAY), DATE_ADD(CURDATE(), INTERVAL -296 DAY), 3, 1, 285.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 481860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 481860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 481860 MINUTE)),
(6, 'BK-20435', 20, 3, DATE_ADD(CURDATE(), INTERVAL -322 DAY), DATE_ADD(CURDATE(), INTERVAL -320 DAY), 2, 1, 440.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 481860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 481860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 481860 MINUTE)),
(7, 'BK-20444', 17, 5, DATE_ADD(CURDATE(), INTERVAL -294 DAY), DATE_ADD(CURDATE(), INTERVAL -291 DAY), 3, 2, 270.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 478980 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 478980 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 478980 MINUTE)),
(8, 'BK-20447', 10, 6, DATE_ADD(CURDATE(), INTERVAL -307 DAY), DATE_ADD(CURDATE(), INTERVAL -305 DAY), 2, 1, 190.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 477540 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 477540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 477540 MINUTE)),
(9, 'BK-20452', 19, 3, DATE_ADD(CURDATE(), INTERVAL -306 DAY), DATE_ADD(CURDATE(), INTERVAL -303 DAY), 3, 4, 660.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 463140 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 463140 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 463140 MINUTE)),
(10, 'BK-20461', 15, 7, DATE_ADD(CURDATE(), INTERVAL -296 DAY), DATE_ADD(CURDATE(), INTERVAL -292 DAY), 4, 1, 960.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 457380 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 457380 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 457380 MINUTE)),
(11, 'BK-20467', 11, 2, DATE_ADD(CURDATE(), INTERVAL -304 DAY), DATE_ADD(CURDATE(), INTERVAL -301 DAY), 3, 3, 1260.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 453060 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 453060 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 453060 MINUTE)),
(12, 'BK-20474', 14, 1, DATE_ADD(CURDATE(), INTERVAL -279 DAY), DATE_ADD(CURDATE(), INTERVAL -277 DAY), 2, 1, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 447300 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 447300 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 447300 MINUTE)),
(13, 'BK-20478', 8, 1, DATE_ADD(CURDATE(), INTERVAL -271 DAY), DATE_ADD(CURDATE(), INTERVAL -269 DAY), 2, 3, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 447300 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 447300 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 447300 MINUTE)),
(14, 'BK-20481', 16, 4, DATE_ADD(CURDATE(), INTERVAL -300 DAY), DATE_ADD(CURDATE(), INTERVAL -295 DAY), 5, 4, 1000.00, 'expired', DATE_ADD(DATE_SUB(NOW(), INTERVAL 441540 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 441540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 441540 MINUTE)),
(15, 'BK-20188', 6, 4, DATE_ADD(CURDATE(), INTERVAL -270 DAY), DATE_ADD(CURDATE(), INTERVAL -267 DAY), 3, 2, 600.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 431460 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 431460 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 431460 MINUTE)),
(16, 'BK-20491', 19, 7, DATE_ADD(CURDATE(), INTERVAL -264 DAY), DATE_ADD(CURDATE(), INTERVAL -261 DAY), 3, 4, 720.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 428580 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 428580 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 428580 MINUTE)),
(17, 'BK-20494', 19, 5, DATE_ADD(CURDATE(), INTERVAL -282 DAY), DATE_ADD(CURDATE(), INTERVAL -280 DAY), 2, 3, 180.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 421380 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 421380 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 421380 MINUTE)),
(18, 'BK-20496', 19, 5, DATE_ADD(CURDATE(), INTERVAL -268 DAY), DATE_ADD(CURDATE(), INTERVAL -265 DAY), 3, 1, 270.00, 'cancelled_staff', DATE_ADD(DATE_SUB(NOW(), INTERVAL 414180 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 414180 MINUTE), 'Work commitment', 19, DATE_ADD(DATE_SUB(NOW(), INTERVAL 414180 MINUTE), INTERVAL 186 HOUR), 'not_refunded', DATE_SUB(NOW(), INTERVAL 414180 MINUTE)),
(19, 'BK-20502', 19, 7, DATE_ADD(CURDATE(), INTERVAL -249 DAY), DATE_ADD(CURDATE(), INTERVAL -245 DAY), 4, 3, 960.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 411300 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 411300 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 411300 MINUTE)),
(20, 'BK-20510', 9, 5, DATE_ADD(CURDATE(), INTERVAL -253 DAY), DATE_ADD(CURDATE(), INTERVAL -249 DAY), 4, 2, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 409860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 409860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 409860 MINUTE)),
(21, 'BK-20518', 18, 6, DATE_ADD(CURDATE(), INTERVAL -252 DAY), DATE_ADD(CURDATE(), INTERVAL -249 DAY), 3, 2, 285.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 394020 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 394020 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 394020 MINUTE)),
(22, 'BK-20523', 17, 4, DATE_ADD(CURDATE(), INTERVAL -260 DAY), DATE_ADD(CURDATE(), INTERVAL -256 DAY), 4, 4, 800.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 389700 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 389700 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 389700 MINUTE)),
(23, 'BK-20526', 14, 4, DATE_ADD(CURDATE(), INTERVAL -250 DAY), DATE_ADD(CURDATE(), INTERVAL -247 DAY), 3, 3, 600.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 385380 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 385380 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 385380 MINUTE)),
(24, 'BK-20531', 19, 3, DATE_ADD(CURDATE(), INTERVAL -237 DAY), DATE_ADD(CURDATE(), INTERVAL -234 DAY), 3, 4, 660.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 382500 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 382500 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 382500 MINUTE)),
(25, 'BK-20534', 20, 7, DATE_ADD(CURDATE(), INTERVAL -227 DAY), DATE_ADD(CURDATE(), INTERVAL -224 DAY), 3, 3, 720.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 350820 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 350820 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 350820 MINUTE)),
(26, 'BK-20540', 10, 6, DATE_ADD(CURDATE(), INTERVAL -213 DAY), DATE_ADD(CURDATE(), INTERVAL -210 DAY), 3, 2, 285.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 340740 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 340740 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 340740 MINUTE)),
(27, 'BK-20543', 9, 1, DATE_ADD(CURDATE(), INTERVAL -210 DAY), DATE_ADD(CURDATE(), INTERVAL -208 DAY), 2, 2, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 333540 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 333540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 333540 MINUTE)),
(28, 'BK-20545', 16, 2, DATE_ADD(CURDATE(), INTERVAL -215 DAY), DATE_ADD(CURDATE(), INTERVAL -211 DAY), 4, 4, 1680.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 333540 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 333540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 333540 MINUTE)),
(29, 'BK-20552', 13, 8, DATE_ADD(CURDATE(), INTERVAL -200 DAY), DATE_ADD(CURDATE(), INTERVAL -196 DAY), 4, 5, 1040.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 330660 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 330660 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 330660 MINUTE)),
(30, 'BK-20560', 15, 3, DATE_ADD(CURDATE(), INTERVAL -209 DAY), DATE_ADD(CURDATE(), INTERVAL -205 DAY), 4, 3, 880.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 330660 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 330660 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 330660 MINUTE)),
(31, 'BK-20567', 14, 5, DATE_ADD(CURDATE(), INTERVAL -213 DAY), DATE_ADD(CURDATE(), INTERVAL -211 DAY), 2, 3, 180.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 320580 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 320580 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 320580 MINUTE)),
(32, 'BK-20412', 6, 3, DATE_ADD(CURDATE(), INTERVAL -190 DAY), DATE_ADD(CURDATE(), INTERVAL -187 DAY), 3, 4, 660.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 316260 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 316260 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 316260 MINUTE)),
(33, 'BK-20577', 18, 1, DATE_ADD(CURDATE(), INTERVAL -181 DAY), DATE_ADD(CURDATE(), INTERVAL -178 DAY), 3, 4, 540.00, 'cancelled_admin', DATE_ADD(DATE_SUB(NOW(), INTERVAL 314820 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 314820 MINUTE), 'Maintenance: air-conditioning repair', 3, DATE_ADD(DATE_SUB(NOW(), INTERVAL 314820 MINUTE), INTERVAL 58 HOUR), 'refunded', DATE_SUB(NOW(), INTERVAL 314820 MINUTE)),
(34, 'BK-20579', 18, 2, DATE_ADD(CURDATE(), INTERVAL -209 DAY), DATE_ADD(CURDATE(), INTERVAL -207 DAY), 2, 3, 840.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 309060 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 309060 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 309060 MINUTE)),
(35, 'BK-20587', 8, 1, DATE_ADD(CURDATE(), INTERVAL -199 DAY), DATE_ADD(CURDATE(), INTERVAL -194 DAY), 5, 1, 900.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 303300 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 303300 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 303300 MINUTE)),
(36, 'BK-20596', 19, 1, DATE_ADD(CURDATE(), INTERVAL -175 DAY), DATE_ADD(CURDATE(), INTERVAL -173 DAY), 2, 1, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 301860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 301860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 301860 MINUTE)),
(37, 'BK-20599', 20, 4, DATE_ADD(CURDATE(), INTERVAL -205 DAY), DATE_ADD(CURDATE(), INTERVAL -203 DAY), 2, 4, 400.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 301860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 301860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 301860 MINUTE)),
(38, 'BK-20607', 10, 3, DATE_ADD(CURDATE(), INTERVAL -174 DAY), DATE_ADD(CURDATE(), INTERVAL -172 DAY), 2, 4, 440.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 293220 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 293220 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 293220 MINUTE)),
(39, 'BK-20614', 18, 6, DATE_ADD(CURDATE(), INTERVAL -179 DAY), DATE_ADD(CURDATE(), INTERVAL -174 DAY), 5, 4, 475.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 284580 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 284580 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 284580 MINUTE)),
(40, 'BK-20623', 15, 7, DATE_ADD(CURDATE(), INTERVAL -168 DAY), DATE_ADD(CURDATE(), INTERVAL -166 DAY), 2, 3, 480.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 278820 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 278820 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 278820 MINUTE)),
(41, 'BK-20627', 10, 7, DATE_ADD(CURDATE(), INTERVAL -167 DAY), DATE_ADD(CURDATE(), INTERVAL -164 DAY), 3, 3, 720.00, 'cancelled_staff', DATE_ADD(DATE_SUB(NOW(), INTERVAL 271620 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 271620 MINUTE), 'Work commitment', 10, DATE_ADD(DATE_SUB(NOW(), INTERVAL 271620 MINUTE), INTERVAL 71 HOUR), 'not_refunded', DATE_SUB(NOW(), INTERVAL 271620 MINUTE)),
(42, 'BK-20635', 17, 1, DATE_ADD(CURDATE(), INTERVAL -166 DAY), DATE_ADD(CURDATE(), INTERVAL -164 DAY), 2, 3, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 268740 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 268740 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 268740 MINUTE)),
(43, 'BK-20639', 10, 2, DATE_ADD(CURDATE(), INTERVAL -154 DAY), DATE_ADD(CURDATE(), INTERVAL -149 DAY), 5, 3, 2100.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 265860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 265860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 265860 MINUTE)),
(44, 'BK-20645', 7, 3, DATE_ADD(CURDATE(), INTERVAL -165 DAY), DATE_ADD(CURDATE(), INTERVAL -160 DAY), 5, 3, 1100.00, 'expired', DATE_ADD(DATE_SUB(NOW(), INTERVAL 265860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 265860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 265860 MINUTE)),
(45, 'BK-20654', 10, 3, DATE_ADD(CURDATE(), INTERVAL -144 DAY), DATE_ADD(CURDATE(), INTERVAL -139 DAY), 5, 3, 1100.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 261540 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 261540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 261540 MINUTE)),
(46, 'BK-20663', 9, 2, DATE_ADD(CURDATE(), INTERVAL -140 DAY), DATE_ADD(CURDATE(), INTERVAL -135 DAY), 5, 3, 2100.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 251460 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 251460 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 251460 MINUTE)),
(47, 'BK-20671', 19, 4, DATE_ADD(CURDATE(), INTERVAL -149 DAY), DATE_ADD(CURDATE(), INTERVAL -146 DAY), 3, 4, 600.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 251460 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 251460 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 251460 MINUTE)),
(48, 'BK-20677', 6, 6, DATE_ADD(CURDATE(), INTERVAL -150 DAY), DATE_ADD(CURDATE(), INTERVAL -148 DAY), 2, 3, 190.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 244260 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 244260 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 244260 MINUTE)),
(49, 'BK-20684', 16, 5, DATE_ADD(CURDATE(), INTERVAL -136 DAY), DATE_ADD(CURDATE(), INTERVAL -131 DAY), 5, 1, 450.00, 'cancelled_staff', DATE_ADD(DATE_SUB(NOW(), INTERVAL 239940 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 239940 MINUTE), 'Change of travel plans', 16, DATE_ADD(DATE_SUB(NOW(), INTERVAL 239940 MINUTE), INTERVAL 143 HOUR), 'none', DATE_SUB(NOW(), INTERVAL 239940 MINUTE)),
(50, 'BK-20689', 20, 7, DATE_ADD(CURDATE(), INTERVAL -150 DAY), DATE_ADD(CURDATE(), INTERVAL -148 DAY), 2, 3, 480.00, 'cancelled_admin', DATE_ADD(DATE_SUB(NOW(), INTERVAL 234180 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 234180 MINUTE), 'Maintenance: air-conditioning repair', 3, DATE_ADD(DATE_SUB(NOW(), INTERVAL 234180 MINUTE), INTERVAL 100 HOUR), 'refunded', DATE_SUB(NOW(), INTERVAL 234180 MINUTE)),
(51, 'BK-20692', 8, 7, DATE_ADD(CURDATE(), INTERVAL -154 DAY), DATE_ADD(CURDATE(), INTERVAL -151 DAY), 3, 4, 720.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 232740 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 232740 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 232740 MINUTE)),
(52, 'BK-20698', 10, 2, DATE_ADD(CURDATE(), INTERVAL -123 DAY), DATE_ADD(CURDATE(), INTERVAL -120 DAY), 3, 4, 1260.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 225540 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 225540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 225540 MINUTE)),
(53, 'BK-20707', 7, 5, DATE_ADD(CURDATE(), INTERVAL -149 DAY), DATE_ADD(CURDATE(), INTERVAL -144 DAY), 5, 4, 450.00, 'cancelled_admin', DATE_ADD(DATE_SUB(NOW(), INTERVAL 224100 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 224100 MINUTE), 'Maintenance: air-conditioning repair', 3, DATE_ADD(DATE_SUB(NOW(), INTERVAL 224100 MINUTE), INTERVAL 51 HOUR), 'refunded', DATE_SUB(NOW(), INTERVAL 224100 MINUTE)),
(54, 'BK-20712', 11, 4, DATE_ADD(CURDATE(), INTERVAL -129 DAY), DATE_ADD(CURDATE(), INTERVAL -127 DAY), 2, 1, 400.00, 'expired', DATE_ADD(DATE_SUB(NOW(), INTERVAL 214020 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 214020 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 214020 MINUTE)),
(55, 'BK-20721', 12, 1, DATE_ADD(CURDATE(), INTERVAL -120 DAY), DATE_ADD(CURDATE(), INTERVAL -118 DAY), 2, 4, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 201060 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 201060 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 201060 MINUTE)),
(56, 'BK-20729', 10, 5, DATE_ADD(CURDATE(), INTERVAL -112 DAY), DATE_ADD(CURDATE(), INTERVAL -109 DAY), 3, 2, 270.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 198180 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 198180 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 198180 MINUTE)),
(57, 'BK-20736', 17, 3, DATE_ADD(CURDATE(), INTERVAL -96 DAY), DATE_ADD(CURDATE(), INTERVAL -93 DAY), 3, 3, 660.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 195300 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 195300 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 195300 MINUTE)),
(58, 'BK-20738', 6, 6, DATE_ADD(CURDATE(), INTERVAL -110 DAY), DATE_ADD(CURDATE(), INTERVAL -108 DAY), 2, 2, 190.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 186660 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 186660 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 186660 MINUTE)),
(59, 'BK-20747', 8, 2, DATE_ADD(CURDATE(), INTERVAL -100 DAY), DATE_ADD(CURDATE(), INTERVAL -97 DAY), 3, 6, 1260.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 172260 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 172260 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 172260 MINUTE)),
(60, 'BK-20754', 14, 1, DATE_ADD(CURDATE(), INTERVAL -98 DAY), DATE_ADD(CURDATE(), INTERVAL -96 DAY), 2, 2, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 157860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 157860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 157860 MINUTE)),
(61, 'BK-20758', 12, 1, DATE_ADD(CURDATE(), INTERVAL -86 DAY), DATE_ADD(CURDATE(), INTERVAL -84 DAY), 2, 4, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 149220 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 149220 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 149220 MINUTE)),
(62, 'BK-20767', 8, 5, DATE_ADD(CURDATE(), INTERVAL -76 DAY), DATE_ADD(CURDATE(), INTERVAL -73 DAY), 3, 1, 270.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 144900 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 144900 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 144900 MINUTE)),
(63, 'BK-20772', 14, 3, DATE_ADD(CURDATE(), INTERVAL -76 DAY), DATE_ADD(CURDATE(), INTERVAL -74 DAY), 2, 4, 440.00, 'cancelled_staff', DATE_ADD(DATE_SUB(NOW(), INTERVAL 143460 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 143460 MINUTE), 'Change of travel plans', 14, DATE_ADD(DATE_SUB(NOW(), INTERVAL 143460 MINUTE), INTERVAL 180 HOUR), 'not_refunded', DATE_SUB(NOW(), INTERVAL 143460 MINUTE)),
(64, 'BK-20779', 8, 3, DATE_ADD(CURDATE(), INTERVAL -56 DAY), DATE_ADD(CURDATE(), INTERVAL -54 DAY), 2, 4, 440.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 137700 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 137700 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 137700 MINUTE)),
(65, 'BK-20785', 8, 7, DATE_ADD(CURDATE(), INTERVAL -54 DAY), DATE_ADD(CURDATE(), INTERVAL -52 DAY), 2, 4, 480.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 133380 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 133380 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 133380 MINUTE)),
(66, 'BK-20792', 20, 1, DATE_ADD(CURDATE(), INTERVAL -75 DAY), DATE_ADD(CURDATE(), INTERVAL -72 DAY), 3, 2, 540.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 129060 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 129060 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 129060 MINUTE)),
(67, 'BK-20798', 18, 1, DATE_ADD(CURDATE(), INTERVAL -49 DAY), DATE_ADD(CURDATE(), INTERVAL -46 DAY), 3, 2, 540.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 117540 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 117540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 117540 MINUTE)),
(68, 'BK-20804', 6, 6, DATE_ADD(CURDATE(), INTERVAL -60 DAY), DATE_ADD(CURDATE(), INTERVAL -57 DAY), 3, 4, 285.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 114660 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 114660 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 114660 MINUTE)),
(69, 'BK-20806', 9, 4, DATE_ADD(CURDATE(), INTERVAL -60 DAY), DATE_ADD(CURDATE(), INTERVAL -57 DAY), 3, 2, 600.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 107460 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 107460 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 107460 MINUTE)),
(70, 'BK-20811', 12, 3, DATE_ADD(CURDATE(), INTERVAL -40 DAY), DATE_ADD(CURDATE(), INTERVAL -37 DAY), 3, 3, 660.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 107460 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 107460 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 107460 MINUTE)),
(71, 'BK-20814', 17, 7, DATE_ADD(CURDATE(), INTERVAL -36 DAY), DATE_ADD(CURDATE(), INTERVAL -32 DAY), 4, 4, 960.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 93060 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 93060 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 93060 MINUTE)),
(72, 'BK-20819', 10, 7, DATE_ADD(CURDATE(), INTERVAL -45 DAY), DATE_ADD(CURDATE(), INTERVAL -43 DAY), 2, 4, 480.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 85860 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 85860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 85860 MINUTE)),
(73, 'BK-20827', 17, 3, DATE_ADD(CURDATE(), INTERVAL -25 DAY), DATE_ADD(CURDATE(), INTERVAL -21 DAY), 4, 4, 880.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 82980 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 82980 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 82980 MINUTE)),
(74, 'BK-20836', 10, 7, DATE_ADD(CURDATE(), INTERVAL -23 DAY), DATE_ADD(CURDATE(), INTERVAL -18 DAY), 5, 4, 1200.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 81540 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 81540 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 81540 MINUTE)),
(75, 'BK-20841', 20, 1, DATE_ADD(CURDATE(), INTERVAL -18 DAY), DATE_ADD(CURDATE(), INTERVAL -16 DAY), 2, 3, 360.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 80100 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 80100 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 80100 MINUTE)),
(76, 'BK-20850', 6, 1, DATE_ADD(CURDATE(), INTERVAL -40 DAY), DATE_ADD(CURDATE(), INTERVAL -37 DAY), 3, 4, 540.00, 'cancelled_staff', DATE_ADD(DATE_SUB(NOW(), INTERVAL 78660 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 78660 MINUTE), 'Change of travel plans', 6, DATE_ADD(DATE_SUB(NOW(), INTERVAL 78660 MINUTE), INTERVAL 111 HOUR), 'not_refunded', DATE_SUB(NOW(), INTERVAL 78660 MINUTE)),
(77, 'BK-20859', 11, 4, DATE_ADD(CURDATE(), INTERVAL -28 DAY), DATE_ADD(CURDATE(), INTERVAL -25 DAY), 3, 1, 600.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 71460 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 71460 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 71460 MINUTE)),
(78, 'BK-20868', 9, 3, DATE_ADD(CURDATE(), INTERVAL -44 DAY), DATE_ADD(CURDATE(), INTERVAL -41 DAY), 3, 3, 660.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 70020 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 70020 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 70020 MINUTE)),
(79, 'BK-20870', 14, 4, DATE_ADD(CURDATE(), INTERVAL -9 DAY), DATE_ADD(CURDATE(), INTERVAL -6 DAY), 3, 4, 600.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 67140 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 67140 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 67140 MINUTE)),
(80, 'BK-20873', 6, 2, DATE_ADD(CURDATE(), INTERVAL -15 DAY), DATE_ADD(CURDATE(), INTERVAL -13 DAY), 2, 3, 840.00, 'cancelled_admin', DATE_ADD(DATE_SUB(NOW(), INTERVAL 64260 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 64260 MINUTE), 'Maintenance: water tank replacement', 3, DATE_ADD(DATE_SUB(NOW(), INTERVAL 64260 MINUTE), INTERVAL 271 HOUR), 'refunded', DATE_SUB(NOW(), INTERVAL 64260 MINUTE)),
(81, 'BK-20879', 15, 5, DATE_ADD(CURDATE(), INTERVAL -26 DAY), DATE_ADD(CURDATE(), INTERVAL -24 DAY), 2, 3, 180.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 62820 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 62820 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 62820 MINUTE)),
(82, 'BK-20884', 8, 5, DATE_ADD(CURDATE(), INTERVAL -1 DAY), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 9, 1, 810.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 57060 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 57060 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 57060 MINUTE)),
(83, 'BK-20892', 7, 1, DATE_ADD(CURDATE(), INTERVAL -14 DAY), DATE_ADD(CURDATE(), INTERVAL -11 DAY), 3, 4, 540.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 49860 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 49860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 49860 MINUTE)),
(84, 'BK-20897', 17, 3, DATE_ADD(CURDATE(), INTERVAL -30 DAY), DATE_ADD(CURDATE(), INTERVAL -28 DAY), 2, 4, 440.00, 'expired', DATE_ADD(DATE_SUB(NOW(), INTERVAL 46980 MINUTE), INTERVAL 24 HOUR), '1.2', DATE_SUB(NOW(), INTERVAL 46980 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 46980 MINUTE)),
(85, 'BK-20903', 10, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 2, 4, 840.00, 'cancelled_admin', DATE_ADD(DATE_SUB(NOW(), INTERVAL 42660 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 42660 MINUTE), 'Maintenance: plumbing', 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '15:00:00'), 'refunded', DATE_SUB(NOW(), INTERVAL 42660 MINUTE)),
(86, 'BK-20877', 6, 3, DATE_ADD(CURDATE(), INTERVAL 9 DAY), DATE_ADD(CURDATE(), INTERVAL 13 DAY), 4, 4, 880.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 36900 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 36900 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 36900 MINUTE)),
(87, 'BK-20919', 19, 6, DATE_ADD(CURDATE(), INTERVAL -8 DAY), DATE_ADD(CURDATE(), INTERVAL -6 DAY), 2, 4, 190.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 35460 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 35460 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 35460 MINUTE)),
(88, 'BK-20926', 15, 2, DATE_ADD(CURDATE(), INTERVAL 27 DAY), DATE_ADD(CURDATE(), INTERVAL 31 DAY), 4, 6, 1680.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 29700 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 29700 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 29700 MINUTE)),
(89, 'BK-20934', 9, 1, DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 6 DAY), 3, 3, 540.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 28260 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 28260 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 28260 MINUTE)),
(90, 'BK-20941', 19, 1, DATE_ADD(CURDATE(), INTERVAL 23 DAY), DATE_ADD(CURDATE(), INTERVAL 27 DAY), 4, 4, 720.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 25380 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 25380 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 25380 MINUTE)),
(91, 'BK-20948', 7, 2, DATE_ADD(CURDATE(), INTERVAL -11 DAY), DATE_ADD(CURDATE(), INTERVAL -8 DAY), 3, 4, 1260.00, 'completed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 25380 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 25380 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 25380 MINUTE)),
(92, 'BK-20957', 17, 7, DATE_ADD(CURDATE(), INTERVAL 14 DAY), DATE_ADD(CURDATE(), INTERVAL 17 DAY), 3, 3, 720.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 22500 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 22500 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 22500 MINUTE)),
(93, 'BK-20963', 7, 1, DATE_ADD(CURDATE(), INTERVAL 11 DAY), DATE_ADD(CURDATE(), INTERVAL 14 DAY), 3, 4, 540.00, 'cancelled_staff', DATE_ADD(DATE_SUB(NOW(), INTERVAL 16740 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 16740 MINUTE), 'Work commitment', 7, DATE_ADD(DATE_SUB(NOW(), INTERVAL 16740 MINUTE), INTERVAL 94 HOUR), 'none', DATE_SUB(NOW(), INTERVAL 16740 MINUTE)),
(94, 'BK-20969', 16, 6, DATE_ADD(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY), 3, 3, 285.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 13860 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 13860 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 13860 MINUTE)),
(95, 'BK-20975', 20, 3, DATE_ADD(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 32 DAY), 2, 4, 440.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 12420 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 12420 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 12420 MINUTE)),
(96, 'BK-20980', 15, 5, DATE_ADD(CURDATE(), INTERVAL 45 DAY), DATE_ADD(CURDATE(), INTERVAL 48 DAY), 3, 3, 270.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 8100 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 8100 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 8100 MINUTE)),
(97, 'BK-20983', 9, 7, DATE_ADD(CURDATE(), INTERVAL 60 DAY), DATE_ADD(CURDATE(), INTERVAL 63 DAY), 3, 3, 720.00, 'confirmed', DATE_ADD(DATE_SUB(NOW(), INTERVAL 5220 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 5220 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 5220 MINUTE)),
(98, 'BK-20988', 7, 3, DATE_ADD(CURDATE(), INTERVAL 19 DAY), DATE_ADD(CURDATE(), INTERVAL 22 DAY), 3, 3, 660.00, 'pending_payment', DATE_ADD(DATE_SUB(NOW(), INTERVAL 900 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 900 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 900 MINUTE)),
(99, 'BK-20931', 6, 4, DATE_ADD(CURDATE(), INTERVAL 21 DAY), DATE_ADD(CURDATE(), INTERVAL 25 DAY), 4, 1, 800.00, 'pending_payment', DATE_ADD(DATE_SUB(NOW(), INTERVAL 338 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 338 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 338 MINUTE)),
(100, 'BK-20998', 18, 7, DATE_ADD(CURDATE(), INTERVAL 40 DAY), DATE_ADD(CURDATE(), INTERVAL 43 DAY), 3, 1, 720.00, 'pending_payment', DATE_ADD(DATE_SUB(NOW(), INTERVAL 120 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 120 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 120 MINUTE)),
(101, 'BK-21002', 16, 2, DATE_ADD(CURDATE(), INTERVAL 55 DAY), DATE_ADD(CURDATE(), INTERVAL 58 DAY), 3, 6, 1260.00, 'pending_payment', DATE_ADD(DATE_SUB(NOW(), INTERVAL 30 MINUTE), INTERVAL 24 HOUR), '1.3', DATE_SUB(NOW(), INTERVAL 30 MINUTE), NULL, NULL, NULL, 'none', DATE_SUB(NOW(), INTERVAL 30 MINUTE));

INSERT INTO payments (booking_id, reference, amount, method, provider, status, paid_at, refunded_at) VALUES
(1, 'PAY-482148', 720.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 529380 MINUTE), INTERVAL 505 MINUTE), NULL),
(2, 'PAY-482234', 270.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 517860 MINUTE), INTERVAL 621 MINUTE), NULL),
(3, 'PAY-482257', 1260.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 491940 MINUTE), INTERVAL 313 MINUTE), NULL),
(4, 'PAY-482314', 400.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 489060 MINUTE), INTERVAL 319 MINUTE), NULL),
(5, 'PAY-482393', 285.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 481860 MINUTE), INTERVAL 290 MINUTE), NULL),
(6, 'PAY-482410', 440.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 481860 MINUTE), INTERVAL 309 MINUTE), NULL),
(7, 'PAY-482502', 270.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 478980 MINUTE), INTERVAL 115 MINUTE), NULL),
(8, 'PAY-482586', 190.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 477540 MINUTE), INTERVAL 490 MINUTE), NULL),
(9, 'PAY-482653', 660.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 463140 MINUTE), INTERVAL 198 MINUTE), NULL),
(10, 'PAY-482696', 960.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 457380 MINUTE), INTERVAL 126 MINUTE), NULL),
(11, 'PAY-482758', 1260.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 453060 MINUTE), INTERVAL 85 MINUTE), NULL),
(12, 'PAY-482788', 360.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 447300 MINUTE), INTERVAL 840 MINUTE), NULL),
(13, 'PAY-482809', 360.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 447300 MINUTE), INTERVAL 131 MINUTE), NULL),
(15, 'PAY-482886', 600.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 431460 MINUTE), INTERVAL 471 MINUTE), NULL),
(16, 'PAY-482935', 720.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 428580 MINUTE), INTERVAL 449 MINUTE), NULL),
(17, 'PAY-483018', 180.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 421380 MINUTE), INTERVAL 71 MINUTE), NULL),
(18, 'PAY-483055', 270.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 414180 MINUTE), INTERVAL 226 MINUTE), NULL),
(19, 'PAY-483150', 960.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 411300 MINUTE), INTERVAL 170 MINUTE), NULL),
(20, 'PAY-483183', 360.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 409860 MINUTE), INTERVAL 86 MINUTE), NULL),
(21, 'PAY-483194', 285.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 394020 MINUTE), INTERVAL 471 MINUTE), NULL),
(22, 'PAY-483242', 800.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 389700 MINUTE), INTERVAL 247 MINUTE), NULL),
(23, 'PAY-483289', 600.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 385380 MINUTE), INTERVAL 890 MINUTE), NULL),
(24, 'PAY-483309', 660.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 382500 MINUTE), INTERVAL 249 MINUTE), NULL),
(25, 'PAY-483400', 720.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 350820 MINUTE), INTERVAL 687 MINUTE), NULL),
(26, 'PAY-483465', 285.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 340740 MINUTE), INTERVAL 567 MINUTE), NULL),
(27, 'PAY-483558', 360.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 333540 MINUTE), INTERVAL 282 MINUTE), NULL),
(28, 'PAY-483578', 1680.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 333540 MINUTE), INTERVAL 179 MINUTE), NULL),
(29, 'PAY-483665', 1040.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 330660 MINUTE), INTERVAL 854 MINUTE), NULL),
(30, 'PAY-483732', 880.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 330660 MINUTE), INTERVAL 489 MINUTE), NULL),
(31, 'PAY-483794', 180.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 320580 MINUTE), INTERVAL 522 MINUTE), NULL),
(32, 'PAY-483861', 660.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 316260 MINUTE), INTERVAL 622 MINUTE), NULL),
(33, 'PAY-483913', 540.00, 'E-wallet', 'Touch ''n Go eWallet', 'refunded', DATE_ADD(DATE_SUB(NOW(), INTERVAL 314820 MINUTE), INTERVAL 266 MINUTE), DATE_ADD(DATE_ADD(DATE_SUB(NOW(), INTERVAL 314820 MINUTE), INTERVAL 58 HOUR), INTERVAL 2 HOUR)),
(34, 'PAY-483935', 840.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 309060 MINUTE), INTERVAL 700 MINUTE), NULL),
(35, 'PAY-484032', 900.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 303300 MINUTE), INTERVAL 600 MINUTE), NULL),
(36, 'PAY-484065', 360.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 301860 MINUTE), INTERVAL 541 MINUTE), NULL),
(37, 'PAY-484111', 400.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 301860 MINUTE), INTERVAL 609 MINUTE), NULL),
(38, 'PAY-484203', 440.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 293220 MINUTE), INTERVAL 103 MINUTE), NULL),
(39, 'PAY-484258', 475.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 284580 MINUTE), INTERVAL 351 MINUTE), NULL),
(40, 'PAY-484354', 480.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 278820 MINUTE), INTERVAL 888 MINUTE), NULL),
(41, 'PAY-484417', 720.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 271620 MINUTE), INTERVAL 517 MINUTE), NULL),
(42, 'PAY-484512', 360.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 268740 MINUTE), INTERVAL 843 MINUTE), NULL),
(43, 'PAY-484581', 2100.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 265860 MINUTE), INTERVAL 332 MINUTE), NULL),
(45, 'PAY-484606', 1100.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 261540 MINUTE), INTERVAL 895 MINUTE), NULL),
(46, 'PAY-484701', 2100.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 251460 MINUTE), INTERVAL 483 MINUTE), NULL),
(47, 'PAY-484718', 600.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 251460 MINUTE), INTERVAL 540 MINUTE), NULL),
(48, 'PAY-484808', 190.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 244260 MINUTE), INTERVAL 650 MINUTE), NULL),
(50, 'PAY-484889', 480.00, 'FPX Online Banking', 'CIMB Clicks', 'refunded', DATE_ADD(DATE_SUB(NOW(), INTERVAL 234180 MINUTE), INTERVAL 304 MINUTE), DATE_ADD(DATE_ADD(DATE_SUB(NOW(), INTERVAL 234180 MINUTE), INTERVAL 100 HOUR), INTERVAL 2 HOUR)),
(51, 'PAY-484962', 720.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 232740 MINUTE), INTERVAL 39 MINUTE), NULL),
(52, 'PAY-484993', 1260.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 225540 MINUTE), INTERVAL 574 MINUTE), NULL),
(53, 'PAY-485015', 450.00, 'FPX Online Banking', 'CIMB Clicks', 'refunded', DATE_ADD(DATE_SUB(NOW(), INTERVAL 224100 MINUTE), INTERVAL 871 MINUTE), DATE_ADD(DATE_ADD(DATE_SUB(NOW(), INTERVAL 224100 MINUTE), INTERVAL 51 HOUR), INTERVAL 2 HOUR)),
(55, 'PAY-485041', 360.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 201060 MINUTE), INTERVAL 862 MINUTE), NULL),
(56, 'PAY-485115', 270.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 198180 MINUTE), INTERVAL 308 MINUTE), NULL),
(57, 'PAY-485179', 660.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 195300 MINUTE), INTERVAL 493 MINUTE), NULL),
(58, 'PAY-485248', 190.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 186660 MINUTE), INTERVAL 158 MINUTE), NULL),
(59, 'PAY-485283', 1260.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 172260 MINUTE), INTERVAL 530 MINUTE), NULL),
(60, 'PAY-485302', 360.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 157860 MINUTE), INTERVAL 801 MINUTE), NULL),
(61, 'PAY-485356', 360.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 149220 MINUTE), INTERVAL 283 MINUTE), NULL),
(62, 'PAY-485403', 270.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 144900 MINUTE), INTERVAL 315 MINUTE), NULL),
(63, 'PAY-485433', 440.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 143460 MINUTE), INTERVAL 561 MINUTE), NULL),
(64, 'PAY-485488', 440.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 137700 MINUTE), INTERVAL 575 MINUTE), NULL),
(65, 'PAY-485557', 480.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 133380 MINUTE), INTERVAL 900 MINUTE), NULL),
(66, 'PAY-485598', 540.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 129060 MINUTE), INTERVAL 402 MINUTE), NULL),
(67, 'PAY-485661', 540.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 117540 MINUTE), INTERVAL 335 MINUTE), NULL),
(68, 'PAY-485720', 285.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 114660 MINUTE), INTERVAL 689 MINUTE), NULL),
(69, 'PAY-485794', 600.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 107460 MINUTE), INTERVAL 139 MINUTE), NULL),
(70, 'PAY-485817', 660.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 107460 MINUTE), INTERVAL 112 MINUTE), NULL),
(71, 'PAY-485829', 960.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 93060 MINUTE), INTERVAL 157 MINUTE), NULL),
(72, 'PAY-485923', 480.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 85860 MINUTE), INTERVAL 86 MINUTE), NULL),
(73, 'PAY-485967', 880.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 82980 MINUTE), INTERVAL 648 MINUTE), NULL),
(74, 'PAY-486061', 1200.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 81540 MINUTE), INTERVAL 882 MINUTE), NULL),
(75, 'PAY-486158', 360.00, 'E-wallet', 'Touch ''n Go eWallet', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 80100 MINUTE), INTERVAL 399 MINUTE), NULL),
(76, 'PAY-486238', 540.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 78660 MINUTE), INTERVAL 642 MINUTE), NULL),
(77, 'PAY-486279', 600.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 71460 MINUTE), INTERVAL 710 MINUTE), NULL),
(78, 'PAY-486319', 660.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 70020 MINUTE), INTERVAL 102 MINUTE), NULL),
(79, 'PAY-486342', 600.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 67140 MINUTE), INTERVAL 730 MINUTE), NULL),
(80, 'PAY-486409', 840.00, 'FPX Online Banking', 'CIMB Clicks', 'refunded', DATE_ADD(DATE_SUB(NOW(), INTERVAL 64260 MINUTE), INTERVAL 720 MINUTE), DATE_ADD(DATE_ADD(DATE_SUB(NOW(), INTERVAL 64260 MINUTE), INTERVAL 271 HOUR), INTERVAL 2 HOUR)),
(81, 'PAY-486423', 180.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 62820 MINUTE), INTERVAL 342 MINUTE), NULL),
(82, 'PAY-486471', 810.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 57060 MINUTE), INTERVAL 393 MINUTE), NULL),
(83, 'PAY-486500', 540.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 49860 MINUTE), INTERVAL 553 MINUTE), NULL),
(85, 'PAY-486532', 840.00, 'FPX Online Banking', 'CIMB Clicks', 'refunded', DATE_ADD(DATE_SUB(NOW(), INTERVAL 42660 MINUTE), INTERVAL 90 MINUTE), DATE_ADD(TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '15:00:00'), INTERVAL 2 HOUR)),
(86, 'PAY-486622', 880.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 36900 MINUTE), INTERVAL 256 MINUTE), NULL),
(87, 'PAY-486707', 190.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 35460 MINUTE), INTERVAL 247 MINUTE), NULL),
(88, 'PAY-486799', 1680.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 29700 MINUTE), INTERVAL 480 MINUTE), NULL),
(89, 'PAY-486895', 540.00, 'FPX Online Banking', 'Maybank2u', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 28260 MINUTE), INTERVAL 833 MINUTE), NULL),
(90, 'PAY-486942', 720.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 25380 MINUTE), INTERVAL 569 MINUTE), NULL),
(91, 'PAY-486962', 1260.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 25380 MINUTE), INTERVAL 363 MINUTE), NULL),
(92, 'PAY-487054', 720.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 22500 MINUTE), INTERVAL 716 MINUTE), NULL),
(94, 'PAY-487090', 285.00, 'Credit/Debit Card', 'Visa', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 13860 MINUTE), INTERVAL 883 MINUTE), NULL),
(95, 'PAY-487114', 440.00, 'FPX Online Banking', 'CIMB Clicks', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 12420 MINUTE), INTERVAL 400 MINUTE), NULL),
(96, 'PAY-487198', 270.00, 'FPX Online Banking', 'RHB Now', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 8100 MINUTE), INTERVAL 726 MINUTE), NULL),
(97, 'PAY-487211', 720.00, 'E-wallet', 'DuitNow QR', 'paid', DATE_ADD(DATE_SUB(NOW(), INTERVAL 5220 MINUTE), INTERVAL 415 MINUTE), NULL);

INSERT INTO date_locks (user_id, accommodation_id, check_in, check_out, guests, expires_at) VALUES
(17, 3, DATE_ADD(CURDATE(), INTERVAL 34 DAY), DATE_ADD(CURDATE(), INTERVAL 37 DAY), 2, DATE_ADD(NOW(), INTERVAL 12 MINUTE));

INSERT INTO complaints (id, complaint_no, booking_id, user_id, category, subject, status, created_at, updated_at, resolved_at) VALUES
(1, 'C-0098', 15, 6, 'Access card', 'Access card missing', 'resolved', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 268 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 266 DAY), '16:00:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 266 DAY), '16:00:00')),
(2, 'C-0120', 66, 20, 'Cleanliness', 'Unit not cleaned before check-in', 'resolved', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 74 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 74 DAY), '16:00:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 74 DAY), '16:00:00')),
(3, 'C-0131', 54, 11, 'Other', 'Parking bay occupied', 'closed', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 27 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 25 DAY), '16:00:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 25 DAY), '16:00:00')),
(4, 'C-0137', 82, 8, 'Noise', 'Noise from renovation', 'open', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '16:00:00'), NULL),
(5, 'C-0142', 32, 6, 'Facilities / repairs', 'Air-conditioning not working', 'in_review', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 188 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 186 DAY), '16:00:00'), NULL),
(6, 'C-0149', 69, 9, 'Billing', 'Overcharged on payment', 'open', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '16:00:00'), NULL),
(7, 'C-0151', 83, 7, 'Facilities / repairs', 'Water heater broken', 'open', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '16:00:00'), NULL),
(8, 'C-0153', 87, 19, 'Cleanliness', 'Mould in bathroom', 'in_review', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '10:15:00'), TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '16:00:00'), NULL);

INSERT INTO complaint_messages (complaint_id, user_id, is_admin, message, status_change, created_at) VALUES
(1, 6, 0, 'Only one access card was in the key box. The booking terms say two are provided.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 268 DAY), '10:15:00')),
(1, 3, 1, 'Sorry about that. Reception has been told to hand you a second card today.', 'Open → In review', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 267 DAY), '13:16:00')),
(1, 3, 1, 'Second card issued and confirmed with reception. Closing this complaint.', 'In review → Resolved', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 266 DAY), '16:17:00')),
(2, 20, 0, 'Bedsheets were not changed and the bins were full when we arrived.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 74 DAY), '10:15:00')),
(2, 5, 1, 'We have arranged for housekeeping to come within the hour and raised it with the cleaning vendor.', 'Open → Resolved', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 74 DAY), '13:16:00')),
(3, 11, 0, 'Our assigned parking bay was used by another resident the whole stay.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 27 DAY), '10:15:00')),
(3, 3, 1, 'Thanks for reporting. Management office has issued a notice to the resident.', 'Open → Closed', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 25 DAY), '13:16:00')),
(4, 8, 0, 'Renovation next door starts at 8am every day including the weekend.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '10:15:00')),
(5, 6, 0, 'Master bedroom air-con stopped working on the second night. Reception could not fix it.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 188 DAY), '10:15:00')),
(5, 3, 1, 'Thanks, we have asked the property manager to inspect the unit. We will update you here.', 'Open → In review', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 186 DAY), '13:16:00')),
(6, 9, 0, 'I was charged for 4 nights but my stay was 3 nights. Please check.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '10:15:00')),
(7, 7, 0, 'No hot water in the second bathroom since check-in.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '10:15:00')),
(8, 19, 0, 'There is visible mould on the bathroom ceiling.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '10:15:00')),
(8, 5, 1, 'We have scheduled a cleaning contractor. Could you share a photo if possible?', 'Open → In review', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '13:16:00')),
(8, 19, 0, 'Photo sent to the accommodation team email.', NULL, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '16:17:00'));

INSERT INTO blacklist (user_id, reason, reason_type, until_date, added_by, created_at) VALUES
(12, 'Repeated no-show on paid bookings', 'No-show', DATE_ADD(CURDATE(), INTERVAL 103 DAY), 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 19 DAY), '14:00:00')),
(11, 'Damage to property (BK-19870)', 'Property damage', DATE_ADD(CURDATE(), INTERVAL 194 DAY), 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 77 DAY), '11:00:00')),
(13, 'Sub-letting unit to non-staff', 'Policy violation', NULL, 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 125 DAY), '09:00:00')),
(14, 'Unpaid balance from BK-18822', 'Payment issue', DATE_ADD(CURDATE(), INTERVAL -171 DAY), 4, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 349 DAY), '15:00:00'));

INSERT INTO terms (category, title, content, version, is_active, requires_acceptance, sort_order, updated_by, updated_at) VALUES
('terms', 'Booking terms & conditions', '1. Modifications must be made before payment. After payment you may only change the dates or the location, keeping the same number of nights as the original booking.
2. You cannot book two or more locations on the same dates.
3. Payment must be made within 24 hours of submitting a booking. Unpaid bookings are released automatically.
4. Blacklisted staff can sign in but cannot make new bookings.
5. Complaints can only be raised for current or past bookings.
6. Pending payments are pinned at the top of your notifications.
7. You will receive reminders 3 days and 1 day before check-in.
8. Each staff member may book the same accommodation at most 3 times per calendar year.
9. Cancellations are not refunded, except when the booking is cancelled by an admin (e.g. maintenance).
10. Reservations can be made up to 3 months in advance.', '1.3', 1, 1, 1, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '17:00:00')),
('terms', 'Cancellation & refund disclaimer', 'Cancelling a booking yourself, before or after payment, is final and no refund is given. If an admin cancels your booking (for example for maintenance or an emergency closure), the full amount paid is refunded to your original payment method within 7 working days.', '1.3', 1, 1, 2, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '17:00:00')),
('access_card', 'Access card & check-in policy', 'Check-in is from 3:00 pm and check-out is by 12:00 pm. Each unit comes with the number of access cards listed on the unit page. Additional access cards can be requested from the property reception with an RM50 refundable deposit per card (maximum 2 additional cards). A lost access card is charged at RM100 and will be deducted from your payroll. Return all cards to the key box on check-out.', '1.3', 1, 1, 3, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '17:00:00')),
('payment', 'Payment methods & receipts', 'Payments are made through the BookInn payment gateway using FPX online banking, debit/credit card or e-wallet (DuitNow QR, Touch ''n Go eWallet). A receipt (PDF) is available under My bookings as soon as the payment is confirmed. Amounts are in Malaysian Ringgit (RM) and are not claimable as business expenses.', '1.3', 1, 1, 4, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '17:00:00')),
('guideline', 'House rules & booking guidelines', '- Only staff and their immediate family members may stay. Sub-letting is strictly prohibited.
- Do not exceed the maximum number of guests shown for the unit.
- No smoking, pets or parties in any unit.
- Quiet hours are from 10:00 pm to 7:00 am.
- Report damage or faults through Complaints during your stay so the team can respond quickly.
- Leave the unit clean and switch off all appliances on check-out.', '1.3', 1, 1, 5, 3, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '17:00:00'));

INSERT INTO faqs (question, answer, sort_order) VALUES
('How far ahead can I book?', 'Up to 3 months in advance. Dates further out are not selectable in the calendar.', 1),
('How long do I have to pay?', 'You have 24 hours after submitting a booking. The pending payment is pinned in your notifications with a countdown. Unpaid bookings are released automatically.', 2),
('Can I change my booking?', 'Yes. Before payment you can change anything. After payment you can only change the dates or the location, and the number of nights must stay the same.', 3),
('How do I cancel a booking?', 'Go to My bookings & payment and click Cancel on the booking. You will be asked to confirm.', 4),
('Will I get a refund if I cancel?', 'No. Cancellations made by staff are not refunded. If an admin cancels your booking (for example for maintenance), you are refunded in full.', 5),
('Is there a limit on bookings?', 'Yes. You can book the same accommodation at most 3 times per calendar year, and you cannot hold two locations on the same dates.', 6),
('Why can I log in but not book?', 'Your account may be blacklisted. Blacklisted staff can still sign in and view their bookings but cannot make new ones. Contact the accommodation team for details.', 7);

INSERT INTO notifications (user_id, type, title, message, link, booking_id, is_pinned, is_read, created_at) VALUES
(6, 'payment_pending', 'Payment pending · BK-20931', 'Pay for Bayview Apt 7 within 24 hours or the booking will be released.', 'staff/bookings.php', 99, 1, 0, DATE_SUB(NOW(), INTERVAL 338 MINUTE)),
(6, 'complaint_update', 'Complaint #C-0142 updated', 'Admin replied: we have asked the property manager to inspect the unit.', 'staff/complaints.php?id=5', NULL, 0, 0, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 186 DAY), '12:00:00')),
(6, 'booking_confirmed', 'Booking confirmed · BK-20877', 'Payment received for Harbour View 12-05. Your stay is confirmed.', 'staff/bookings.php', 86, 0, 0, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 26 DAY), '15:00:00')),
(6, 'booking_cancelled_admin', 'Booking cancelled by admin · BK-20873', 'Hilltop Bungalow was cancelled for maintenance. A full refund has been issued.', 'staff/bookings.php?tab=cancelled', 80, 0, 1, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 40 DAY), '10:00:00')),
(7, 'payment_pending', 'Payment pending · BK-20988', 'Pay for Harbour View 12-05 within 24 hours or the booking will be released.', 'staff/bookings.php', 98, 1, 0, DATE_SUB(NOW(), INTERVAL 900 MINUTE)),
(18, 'payment_pending', 'Payment pending · BK-20998', 'Pay for Highland Residence 5-2 within 24 hours or the booking will be released.', 'staff/bookings.php', 100, 1, 0, DATE_SUB(NOW(), INTERVAL 120 MINUTE)),
(16, 'payment_pending', 'Payment pending · BK-21002', 'Pay for Hilltop Bungalow within 24 hours or the booking will be released.', 'staff/bookings.php', 101, 1, 0, DATE_SUB(NOW(), INTERVAL 30 MINUTE));

INSERT INTO email_log (user_id, to_email, subject, body, status, created_at) VALUES
(6, 'aisyah@company.com', '[BookInn] Payment pending · BK-20931', 'Please complete payment for Bayview Apt 7 within 24 hours.', 'logged', DATE_SUB(NOW(), INTERVAL 338 MINUTE)),
(6, 'aisyah@company.com', '[BookInn] Booking confirmed · BK-20877', 'Payment received for Harbour View 12-05.', 'logged', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 26 DAY), '15:00:00'));

INSERT INTO audit_logs (user_id, action, entity, entity_ref, details, ip_address, created_at) VALUES
(1, 'login', 'User', NULL, 'Signed in', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '08:53:00')),
(3, 'login', 'User', NULL, 'Signed in', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '09:57:00')),
(6, 'booking.create', 'Booking', 'BK-20931', 'Locked Bayview Apt 7 and submitted booking', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 0 DAY), '12:49:00')),
(3, 'complaint.status', 'Complaint', 'C-0142', 'Status Open → In review', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 186 DAY), '11:38:00')),
(3, 'blocked_dates.create', 'Accommodation', 'Hilltop Bungalow', 'Blocked dates for maintenance: plumbing', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '13:14:00')),
(3, 'booking.cancel_admin', 'Booking', NULL, 'Cancelled Hilltop Bungalow booking (maintenance) · refunded', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 2 DAY), '11:39:00')),
(1, 'user.deactivate', 'User', 'A00015', 'Deactivated Grace Lee', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 12 DAY), '12:43:00')),
(3, 'blacklist.add', 'Blacklist', 'S10988', 'Added Daniel Ong to blacklist', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 19 DAY), '10:40:00')),
(3, 'terms.update', 'Terms', 'Access card & check-in policy', 'Edited access-card policy (v1.3)', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '09:57:00')),
(2, 'permission.update', 'Role', 'Admin', 'Granted report.export to Admin', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 45 DAY), '08:19:00')),
(1, 'user.create', 'User', 'S10781', 'Created staff account Muthu Selvam', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 380 DAY), '15:02:00')),
(5, 'accommodation.update', 'Accommodation', 'Riverside Terrace 18', 'Status set to maintenance', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 25 DAY), '17:23:00')),
(6, 'payment.create', 'Payment', 'BK-20877', 'Paid via FPX Online Banking', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 26 DAY), '10:05:00')),
(9, 'complaint.create', 'Complaint', 'C-0149', 'Submitted complaint: Overcharged on payment', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '12:20:00')),
(7, 'complaint.create', 'Complaint', 'C-0151', 'Submitted complaint: Water heater broken', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 4 DAY), '14:11:00')),
(8, 'complaint.create', 'Complaint', 'C-0137', 'Submitted complaint: Noise from renovation', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '11:08:00')),
(7, 'booking.cancel', 'Booking', NULL, 'Cancelled by staff · Work commitment · not refunded', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 8 DAY), '16:56:00')),
(2, 'login', 'User', NULL, 'Signed in', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '13:33:00')),
(5, 'login', 'User', NULL, 'Signed in', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '16:58:00')),
(4, 'blacklist.add', 'Blacklist', 'S10640', 'Kevin Raj · indefinite', '127.0.0.1', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 125 DAY), '12:53:00'));

INSERT INTO settings (setting_key, setting_value) VALUES
('org_name', 'Company Berhad'),
('team_email', 'accommodation@company.com'),
('team_phone', 'Ext. 4410'),
('team_hours', 'Mon–Fri, 9am–5pm'),
('lock_minutes', '15'),
('payment_window_hours', '24'),
('advance_months', '3'),
('max_per_year', '3'),
('terms_version', '1.3'),
('terms_updated', '');

UPDATE settings SET setting_value = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '%d %b %Y') WHERE setting_key='terms_updated';
-- Preview photos (illustrations; replace with real photos under Admin > Availability > Accommodations)
INSERT INTO accommodation_photos (accommodation_id, path, caption, sort_order) VALUES
(1, 'uploads/accommodations/seed/acc1_1_exterior.jpg', 'Exterior', 1),
(1, 'uploads/accommodations/seed/acc1_2_living.jpg', 'Living area', 2),
(1, 'uploads/accommodations/seed/acc1_3_bedroom.jpg', 'Bedroom', 3),
(2, 'uploads/accommodations/seed/acc2_1_exterior.jpg', 'Exterior', 1),
(2, 'uploads/accommodations/seed/acc2_2_living.jpg', 'Living area', 2),
(2, 'uploads/accommodations/seed/acc2_3_bedroom.jpg', 'Bedroom', 3),
(3, 'uploads/accommodations/seed/acc3_1_exterior.jpg', 'Exterior', 1),
(3, 'uploads/accommodations/seed/acc3_2_living.jpg', 'Living area', 2),
(3, 'uploads/accommodations/seed/acc3_3_bedroom.jpg', 'Bedroom', 3),
(4, 'uploads/accommodations/seed/acc4_1_exterior.jpg', 'Exterior', 1),
(4, 'uploads/accommodations/seed/acc4_2_living.jpg', 'Living area', 2),
(4, 'uploads/accommodations/seed/acc4_3_bedroom.jpg', 'Bedroom', 3),
(5, 'uploads/accommodations/seed/acc5_1_exterior.jpg', 'Exterior', 1),
(5, 'uploads/accommodations/seed/acc5_2_living.jpg', 'Living area', 2),
(5, 'uploads/accommodations/seed/acc5_3_bedroom.jpg', 'Bedroom', 3),
(6, 'uploads/accommodations/seed/acc6_1_exterior.jpg', 'Exterior', 1),
(6, 'uploads/accommodations/seed/acc6_2_living.jpg', 'Living area', 2),
(6, 'uploads/accommodations/seed/acc6_3_bedroom.jpg', 'Bedroom', 3),
(7, 'uploads/accommodations/seed/acc7_1_exterior.jpg', 'Exterior', 1),
(7, 'uploads/accommodations/seed/acc7_2_living.jpg', 'Living area', 2),
(7, 'uploads/accommodations/seed/acc7_3_bedroom.jpg', 'Bedroom', 3),
(8, 'uploads/accommodations/seed/acc8_1_exterior.jpg', 'Exterior', 1),
(8, 'uploads/accommodations/seed/acc8_2_living.jpg', 'Living area', 2),
(8, 'uploads/accommodations/seed/acc8_3_bedroom.jpg', 'Bedroom', 3);

-- Sample pending password reset request (Wong Li Ying)
INSERT INTO password_reset_requests (user_id, status, ip_address, requested_at) VALUES (17, 'pending', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 95 MINUTE));
INSERT INTO notifications (user_id, type, title, message, link, is_read, created_at) VALUES
(1, 'password_reset', 'Password reset requested', 'Wong Li Ying (S10733) asked for a password reset.', 'super/users.php#resets', 0, DATE_SUB(NOW(), INTERVAL 95 MINUTE)),
(2, 'password_reset', 'Password reset requested', 'Wong Li Ying (S10733) asked for a password reset.', 'super/users.php#resets', 0, DATE_SUB(NOW(), INTERVAL 95 MINUTE));
INSERT INTO email_log (user_id, to_email, subject, body, status, created_at) VALUES
(1, 'irfan@company.com', '[BookInn] Password reset requested', 'Wong Li Ying (S10733) asked for a password reset.', 'logged', DATE_SUB(NOW(), INTERVAL 95 MINUTE)),
(2, 'nadia@company.com', '[BookInn] Password reset requested', 'Wong Li Ying (S10733) asked for a password reset.', 'logged', DATE_SUB(NOW(), INTERVAL 95 MINUTE));

SET FOREIGN_KEY_CHECKS = 1;
