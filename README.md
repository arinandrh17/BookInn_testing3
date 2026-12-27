# BookInn — Employee Holiday Accommodation Booking & Management System

PHP 8 + MySQL web system with three roles (Staff, Admin, Super admin), designed in white, black and bumblebee orange (`#FFC82A`).
No Composer or external libraries are needed.

## Run it with Laragon

1. **Copy the folder.** Put the `bookinn` folder in `C:\laragon\www\` so you have `C:\laragon\www\bookinn\index.php`.
2. **Start Laragon.** Click **Start All** (Apache + MySQL).
3. **Import the database.**
   - Open phpMyAdmin (Laragon → **Database**, or http://localhost/phpmyadmin), sign in as `root` with an empty password.
   - Click **Import**, choose `bookinn/database/bookinn.sql`, then click **Import** (or **Go**).
   - The script creates the `bookinn` database itself. You don't need to create it first.
4. **Open the app.** Go to http://localhost/bookinn (or http://bookinn.test if Laragon's auto virtual hosts are on; use **Reload** in Laragon after copying).

If your MySQL password isn't empty, or you use a different port, edit `config/config.php`.

## Run it in GitHub Codespaces (no install, just a browser)

1. Upload this project to a GitHub repository.
2. On the repo page click **Code → Codespaces → Create codespace on main**.
3. Wait for setup (about 2–3 minutes the first time). It installs PHP + MariaDB and imports the demo database automatically.
4. BookInn opens in a new browser tab. If it doesn't, open the **PORTS** tab at the bottom and click the globe icon next to **BookInn (8080)**.

- Reopen it later from github.com → **Code → Codespaces** (or https://github.com/codespaces). It restarts the server automatically.
- To refresh the demo data, run `bash codespaces/reset-db.sh` in the codespace terminal.
- The link is private to your GitHub account. To let someone else open it while it's running, right-click the port in **PORTS → Port Visibility → Public**.
- Stop the codespace when you're done (github.com/codespaces → **⋯ → Stop codespace**) to save your free hours.

## Demo accounts (password for all: `password123`)

| Role | Sign in with | Name |
|---|---|---|
| Staff | `S10234` or `aisyah@company.com` | Nur Aisyah (has a confirmed stay, a pending payment and complaints) |
| Staff (blacklisted) | `S10988` | Daniel Ong (can sign in but cannot book) |
| Admin | `A00012` or `farid@company.com` | Farid Hassan |
| Super admin | `SA0001` or `irfan@company.com` | Mohd Irfan |

There are 15 staff accounts (S10xxx); all use the same password. The login page has quick-fill buttons while `DEMO_MODE` is `true` in `config/config.php`.

Mock dates are **relative to the day you import** the SQL file, so there are always upcoming stays, a pending payment with a live 24-hour countdown, and reminders. Re-import `bookinn.sql` at any time to reset the demo.

## What each role can do

**Staff:** home dashboard and availability calendar (booked / locked / blocked units, never other staff names) · 3-step booking (dates & unit → terms → lock & pay) · simulated payment gateway (FPX, e-wallet, card) and PDF receipts · modify or cancel bookings · complaints with message thread · notifications (pending payments pinned) · help center / FAQ / terms.

**Admin:** dashboard (KPIs, occupancy, needs attention) · all bookings with filters and admin cancellation (with refund) · terms, disclaimers, FAQ and booking rules editor (versioned) · availability grid, block / unblock dates (optionally cancelling and refunding overlapping bookings) · accommodation CRUD with multi-photo upload, cover photo and captions · complaint responses and status · blacklist CRUD · Summary reports with Excel / PDF export.

**Super admin:** user accounts CRUD (create, edit, change role, reset password, activate / deactivate) · role permission matrix · audit trail (read-only) · Summary reports with export.

## Booking rules enforced

1. Before payment: change anything. After payment: only dates or location, keeping the same number of nights.
2. No two bookings on overlapping dates for the same staff member.
3. Payment within 24 hours, otherwise the booking expires and the dates are released.
4. Blacklisted staff can sign in but cannot book.
5. Complaints only for current or past stays.
6. Pending payments are pinned in notifications.
7. Reminders 3 days and 1 day before check-in (in-web + email log).
8. Max 3 bookings of the same accommodation per calendar year.
9. Staff cancellations aren't refunded; admin cancellations are refunded in full.
10. Bookings up to 3 months in advance.

Dates are also held for 15 minutes while a staff member reads the terms (temporary lock), so two people can't grab the same unit.
Rules 3, 8 and 10, plus the hold time, can be changed under **Admin → Bookings → Booking terms & guidelines**.

## Forgotten passwords

1. A user submits **Forgot password** on the sign-in page (staff ID or email). The page shows the same message whether or not the account exists.
2. Every active super admin gets an in-app notification (bell) and an email. A repeat request from the same person doesn't notify them again.
3. **Super admin → User accounts** shows a **Password reset requests** panel. **Reset password** opens that user's form: set a new password and save. The request is marked done and the user is emailed that their password was reset. The password itself is never emailed, so give it to them directly. **Dismiss** closes a request without changes.
4. Every step is recorded in the audit trail.

## Preview photos

Each accommodation comes with 3 illustrated preview photos (exterior, living area, bedroom) in `uploads/accommodations/seed/`.
They appear on booking cards, My bookings, the booking steps, the payment page and admin Bookings. Clicking any photo opens a full-screen gallery (arrow keys / Esc work).
To use real photos: **Admin → Availability → Accommodations → Photos**. You can upload several at once, set the cover and add captions, then delete the illustrations.
Make sure the `uploads` folder is writable (it is by default in Laragon).

## Background tasks

There's no cron job to set up. On page loads (at most every 30 seconds per session) the app expires unpaid bookings, marks finished stays as completed, sends 3-day and 1-day reminders and clears old date locks (`run_scheduler()` in `includes/functions.php`).

## Email

Every email notification is written to the `email_log` table. To actually send email, set `MAIL_ENABLED` to `true` in `config/config.php` and turn on Laragon's mail catcher (Menu → Preferences → Mail Sender), or configure SMTP in `php.ini`.

## Payment gateway

`staff/pay.php` is a **simulation** (no real money moves). To go live, replace its POST handler with a redirect to your provider (e.g. Billplz, toyyibPay, iPay88, Stripe) and confirm the booking in the provider's callback.

## Folder structure

```
bookinn/
├── index.php, login.php, logout.php, forgot_password.php, profile.php, notifications.php, search.php
├── config/config.php          database + app settings
├── includes/                  bootstrap, db, auth, functions, booking_rules, header/footer,
│                              booking filters, pdf.php (PDF writer), xlsx.php (Excel writer)
├── staff/                     home, book, bookings, modify, pay, receipt, complaints, help, terms
├── admin/                     dashboard, bookings (+terms), availability (+accommodations), complaints, blacklist
├── super/                     users, permissions, audit
├── reports/summary.php        booking & complaint records, Excel/PDF export
├── assets/css/style.css, assets/js/app.js
├── uploads/accommodations/    accommodation photos
└── database/bookinn.sql         schema + mock data
```

## Database tables

`roles`, `permissions`, `role_permissions`, `departments`, `users`, `accommodations`, `accommodation_photos`, `blocked_dates`, `date_locks`, `bookings`, `booking_changes`, `payments`, `complaints`, `complaint_messages`, `blacklist`, `terms`, `faqs`, `notifications`, `password_reset_requests`, `email_log`, `audit_logs`, `settings`.
