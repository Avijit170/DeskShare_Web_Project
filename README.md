# DeskShare — Campus Study Space & Resource Reservation System

[![PHP 8.x](https://img.shields.io/badge/PHP-8.x%20OOP-777BB4?style=flat&logo=php&logoColor=white)](https://php.net)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3.x-38B2AC?style=flat&logo=tailwind-css&logoColor=white)](https://tailwindcss.com)
[![MySQL PDO](https://img.shields.io/badge/Database-MySQL%20%7C%20InnoDB-4479A1?style=flat&logo=mysql&logoColor=white)](https://mysql.com)
[![Zero Framework](https://img.shields.io/badge/Framework-Zero%20Dependency-emerald?style=flat)](#tech-stack)
[![Security Hardened](https://img.shields.io/badge/Security-CSRF%20%7C%20XSS%20%7C%20SQLi%20Hardened-blue)](#security-hardening--protections)

> **Peer-to-Peer Campus Study Space & Resource Reservation System**  
> Developed for the **Department of Software Engineering**, **Metropolitan University, Sylhet**.

## Project Documentation (PDFs)

- **Project Proposal**: [DeskShare_Project_Proposal.pdf](docs/DeskShare_Project_Proposal.pdf)
- **Technical Document**: [DeskShare_Technical_Document.pdf](docs/DeskShare_Technical_Document.pdf)
- **User Guide**: [DeskShare_User_Guide.pdf](docs/DeskShare_User_Guide.pdf)

## Live Deployment (One-Click Docker on Railway / Render)

Because DeskShare runs on **PHP 8 + MySQL** (GitHub Pages only supports static HTML/CSS), this repository includes a production `Dockerfile`, `docker-entrypoint.sh`, `railway.toml`, and `render.yaml`:

1. **Railway (Fastest — includes MySQL + PHP in one project)**:
   - Create a New Project on [Railway](https://railway.app) → **Deploy from GitHub repo** (`Avijit170/DeskShare_Web_Project`).
   - Add a **MySQL** service in the same project and link `MYSQL_URL=${{MySQL.MYSQL_URL}}` to the web service.
   - Railway builds `Dockerfile`, auto-initializes tables/demo accounts via `database/init.php`, and gives you a public `https://*.up.railway.app` live link.
2. **Render**:
   - Create a Web Service from `Avijit170/DeskShare_Web_Project` (uses `render.yaml` + `Dockerfile`) and set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
3. **Add Live Link to GitHub Repo**:
   - Copy your live URL and paste it in **GitHub Repo → About (gear icon) → Website** so visitors can launch the live app directly from the repository sidebar.

---

## Table of Contents
- [Project Overview](#project-overview)
- [Tech Stack](#tech-stack)
- [Key Features & Architecture](#key-features--architecture)
- [Security Hardening & Protections](#security-hardening--protections)
- [Setup & Installation Guide](#setup--installation-guide)
- [Demo Accounts](#demo-accounts)
- [RESTful JSON API Documentation](#restful-json-api-documentation)
- [Automated Test Suite](#automated-test-suite)
- [Project Directory Structure](#project-directory-structure)
- [License & Department Credits](#license--department-credits)

---

## Project Overview

**DeskShare** is a secure campus resource booking web application designed to eliminate study space contention and equipment scheduling conflicts for students and faculty.

At universities like Metropolitan University, students frequently experience space competition in quiet study zones, project rooms, discussion cubes, and hardware prototyping stations (e.g., Arduino and Raspberry Pi kits). DeskShare provides a unified, frictionless, real-time portal where students can search available campus assets, check live slot availability, and reserve desks or gear without double-booking collisions. Administrators can review reservations, manage facilities, monitor real-time usage analytics, and export audit logs.

---

## Tech Stack

- **Backend Architecture**: Clean OOP PHP 8.x (no external frameworks, lightweight, zero bloat, native PSR standards).
- **Database Layer**: MySQL (InnoDB engine) accessed via PDO singleton (`Database::getInstance()`) with strict prepared statements, parameter binding, and ACID transaction isolation.
- **Frontend Presentation**: Semantic HTML5, Tailwind CSS (via CDN), custom design tokens, and Lucide Icons.
- **Client Scripting**: Vanilla JavaScript (ES6+ modern async/await, Fetch API, DOM manipulation, no heavy frontend dependencies).
- **Server Environment**: Apache HTTP Server (tested on XAMPP, LAMP, MAMP, native macOS / Linux Homebrew stacks).

---

## Key Features & Architecture

### 1. Concurrency Control & Anti-Collision Engine
DeskShare prevents race conditions through a two-tier anti-collision mechanism:
1. **Pessimistic Locking (`SELECT ... FOR UPDATE`)**: During reservation creation, a transaction locks any existing booking record for the target `(space_id, slot_id, booking_date)` tuple, preventing concurrent transactions from interleaving.
2. **Database Unique Constraint (`no_double_booking`)**: An InnoDB unique compound key on `(space_id, slot_id, booking_date)` enforces strict database-level uniqueness. If an interleaving request occurs, MySQL triggers SQLSTATE `23000`, which DeskShare catches and translates into a clear, user-friendly rejection notice.

### 2. Responsive Campus UI
- Built mobile-first, fluidly scaling from **360px smartphones** up to large desktop monitors.
- Dynamic booking modal with live date pickers and real-time asynchronous availability inspection.
- Accessible keyboard navigation, collapsible mobile drawer, status indicators, and toast/flash notifications.

### 3. Space Directory & Filtering
- Instant multi-criteria search filtering by asset type (`desk`, `cube`, `room`, `equipment`), minimum seat capacity, and text keywords.
- Server-side pagination with clean URL query string synchronization.

### 4. Admin Management, CSV Export & Analytics
- Complete Space CRUD with image file upload management.
- Reservation review queue (approve, reject, cancel) with live status badges.
- **CSV Data Export** (`admin/export_csv.php`): Exports all system reservations to downloadable CSV with UTF-8 BOM encoding for Excel and multilingual support.
- **Live KPI Analytics Dashboard**: Real-time counters for active bookings, pending requests, busiest campus time slots, and most utilized study rooms.

---

## Security Hardening & Protections

| Threat Vector | Mitigation Strategy | Implementation Details |
|---|---|---|
| **Cross-Site Scripting (XSS)** | Strict Output Encoding | `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')` applied to all dynamic outputs across all views and templates. |
| **Cross-Site Request Forgery (CSRF)** | Synchronizer Token Pattern | Cryptographically secure 32-byte tokens generated via `random_bytes(32)`. Validated with constant-time `hash_equals()` on all POST forms and API endpoints. |
| **SQL Injection (SQLi)** | Parameterized PDO Queries | 100% of database interactions utilize prepared statements with bound parameters (`execute([$param])` and `bindValue(..., PDO::PARAM_INT)`). Emulated prepares disabled. |
| **Privilege Escalation** | Server-Side RBAC Guards | Centralized `Auth::requireLogin()` and `Auth::requireAdmin()` guards enforce role authorization on all restricted routes and admin scripts. |
| **Malicious File Uploads** | Strict MIME & Extension Verification | File verification via PHP's `finfo_open(FILEINFO_MIME_TYPE)` strictly admitting `image/jpeg` and `image/png`. Filenames randomized with `bin2hex(random_bytes(16))`. Hard 2MB size limit. |
| **Script Execution in Uploads** | Web Server Isolation | `uploads/.htaccess` disables PHP script engines (`php_flag engine off`) and denies direct access or execution of `.php`, `.phtml`, `.cgi`, `.sh`, `.pl`, and executable scripts. |

---

## Setup & Installation Guide

### Prerequisites
- PHP 8.1 or higher (with `pdo_mysql`, `fileinfo`, `mbstring`, `session` extensions enabled)
- MySQL 5.7+ or MySQL 8.x / MariaDB 10.4+
- Apache Web Server (e.g. XAMPP, MAMP, or native Apache)

### Step 1: Place Files in Web Root
Clone or copy the `deskshare` repository folder into your web server's document root:
- **XAMPP (Windows)**: `C:\xampp\htdocs\deskshare`
- **XAMPP (macOS)**: `/Applications/XAMPP/xamppfiles/htdocs/deskshare`
- **Linux (Apache)**: `/var/www/html/deskshare`

### Step 2: Configure Environment Settings
1. Navigate to the `includes/` directory.
2. Duplicate `config.sample.php` to create `config.php`:
   ```bash
   cp includes/config.sample.php includes/config.php
   ```
3. Open `includes/config.php` and adjust database credentials and `BASE_URL` if needed:
   ```php
   define('DB_HOST',    'localhost');
   define('DB_NAME',    'deskshare');
   define('DB_USER',    'root');
   define('DB_PASS',    '');
   define('DB_CHARSET', 'utf8mb4');
   define('BASE_URL',   'http://localhost/deskshare');
   ```

### Step 3: Initialize Database & Seed Records
You can initialize the database using either the automated CLI script or via phpMyAdmin:

#### Option A: Automated CLI Initialization (Recommended)
Run the automated initialization script from your terminal:
```bash
php database/init.php
```
This script will:
- Create the `deskshare` database with `utf8mb4_unicode_ci`.
- Execute `database/schema.sql` to create tables and default time slots and spaces.
- Seed the admin and student accounts with bcrypt password hashes.

#### Option B: Manual phpMyAdmin Import
1. Open phpMyAdmin (`http://localhost/phpmyadmin`).
2. Create a database named `deskshare`.
3. Import `database/schema.sql`.
4. Run `php database/init.php` to seed the accounts with secure password hashes.

### Step 4: Verify Directory Permissions
Ensure the upload directories are writable by the web server:
```bash
chmod -R 755 uploads/
chmod 644 uploads/.htaccess
```

### Step 5: Launch the Application
Open your web browser and visit:
```
http://localhost/deskshare
```

---

## Demo Accounts

The database seed provides three pre-configured accounts:

| Role | Name | Email Address | Password | Permissions |
|---|---|---|---|---|
| **Admin** | Dr. Rahman (Admin) | `admin@metrouni.edu.bd` | `Admin@1234` | Full access: Space CRUD, Reservation approval/rejection, CSV export, Analytics |
| **Student 1** | Ayesha Siddiqua | `ayesha@student.metrouni.edu.bd` | `Student@1234` | Space discovery, slot booking, dashboard, reservation cancellation |
| **Student 2** | Rafiqul Islam | `rafiq@student.metrouni.edu.bd` | `Student@1234` | Space discovery, slot booking, dashboard, reservation cancellation |

---

## RESTful JSON API Documentation

All API endpoints return JSON and require an authenticated session (`Auth::isLoggedIn()`). Unauthenticated requests receive HTTP `401 Unauthorized`.

### 1. List Spaces
Retrieve a paginated list of active study spaces with average rating data.

- **Endpoint**: `GET /api/spaces.php`
- **Query Parameters**:
  - `type` *(optional, string)*: Filter by type (`desk`, `cube`, `room`, `equipment`).
  - `search` *(optional, string)*: Keyword search for space name or equipment.
  - `min_capacity` *(optional, int)*: Minimum seating capacity.
  - `page` *(optional, int, default: 1)*: Page number (10 items per page).

#### Sample Request:
```http
GET /api/spaces.php?type=desk&min_capacity=1&page=1 HTTP/1.1
Host: localhost
Cookie: PHPSESSID=...
```

#### Sample Response:
```json
{
  "ok": true,
  "spaces": [
    {
      "id": 1,
      "name": "Quiet Desk A1",
      "type": "desk",
      "capacity": 1,
      "equipment": "Power outlet, Reading lamp",
      "description": "Individual study desk in silent zone, ground floor.",
      "image": null,
      "status": "active",
      "created_at": "2026-11-20 00:00:00",
      "avg_rating": 4.5
    }
  ],
  "total": 1,
  "page": 1,
  "per_page": 10,
  "total_pages": 1
}
```

---

### 2. Check Space Availability
Fetch slot availability for a specific space on a chosen date.

- **Endpoint**: `GET /api/availability.php`
- **Query Parameters**:
  - `space_id` *(required, int)*: ID of the study space.
  - `date` *(required, string)*: Date in `YYYY-MM-DD` format (must be today or future).

#### Sample Request:
```http
GET /api/availability.php?space_id=1&date=2026-11-25 HTTP/1.1
Host: localhost
Cookie: PHPSESSID=...
```

#### Sample Response:
```json
{
  "ok": true,
  "space_id": 1,
  "date": "2026-11-25",
  "slots": [
    {
      "id": 1,
      "start_time": "09:00:00",
      "end_time": "11:00:00",
      "available": true
    },
    {
      "id": 2,
      "start_time": "11:00:00",
      "end_time": "13:00:00",
      "available": false
    }
  ]
}
```

---

### 3. Book a Study Space
Reserve a specific slot for a space on a target date.

- **Endpoint**: `POST /api/book_space.php`
- **Headers**:
  - `Content-Type: application/json`
  - `X-CSRF-Token: <csrf_token_from_meta_tag>`
- **Request Body (JSON)**:
  ```json
  {
    "space_id": 1,
    "slot_id": 1,
    "booking_date": "2026-11-25"
  }
  ```

#### Sample Response (200 OK):
```json
{
  "ok": true,
  "reservation_id": 15,
  "message": "Booking submitted! Awaiting admin approval."
}
```

#### Error Response (400 Bad Request — Collision or Past Date):
```json
{
  "ok": false,
  "error": "This slot is already booked. Please choose another."
}
```

---

### 4. Cancel a Reservation
Cancel an existing reservation owned by the user (or by an admin).

- **Endpoint**: `POST /api/cancel_booking.php`
- **Headers**:
  - `Content-Type: application/json`
  - `X-CSRF-Token: <csrf_token_from_meta_tag>`
- **Request Body (JSON)**:
  ```json
  {
    "reservation_id": 15
  }
  ```

#### Sample Response (200 OK):
```json
{
  "ok": true,
  "message": "Reservation cancelled successfully."
}
```

---

## Automated Test Suite

DeskShare includes a self-contained, automated CLI test suite covering critical security defenses and business rule invariants.

### Running the Tests
Execute the test runner from your terminal:
```bash
php tests/run_tests.php
```

### Verified Test Checklist
1. **Strict No Double-Booking**: Attempts to book the identical `space_id + slot_id + booking_date` twice are strictly rejected with an informative error message.
2. **Concurrency / Race Condition Simulation**: Concurrent simultaneous requests triggering database duplicate entry SQLSTATE `23000` are safely rolled back and translated into a friendly notice.
3. **Past Date Rejection**: Reservations for dates prior to today are immediately blocked before database interaction.
4. **Role Guard**: Non-admin student users attempting cross-user cancellations or privileged operations are blocked with `403 Unauthorized`.
5. **Bad Upload Rejection**:
   - Non-image files (plain text, executables) rejected via `finfo` MIME verification.
   - Fake extension masquerade attacks (e.g. `exploit.php.jpg` containing PHP code) detected and rejected.
   - Files exceeding the 2MB size threshold rejected before writing to storage.
6. **SQL Injection Resistance**: Malicious payloads (e.g., `' OR '1'='1`, `'; DROP TABLE users; --`, `' UNION SELECT ...`) handled securely through PDO parameterization with zero data leakage and table integrity preserved.
7. **Cancelling/Rejecting Frees Slot**: Deleting or rejecting a reservation cleanses the compound unique constraint, immediately allowing the slot to be booked by another user.

---

## Project Directory Structure

```
deskshare/
├── admin/
│   ├── export_csv.php       # Reservation export with UTF-8 BOM encoding
│   ├── index.php            # Admin router (requires admin role)
│   ├── reservations.php     # Admin reservation review & approval queue
│   └── spaces_manage.php    # Admin space CRUD & image management
├── api/
│   ├── availability.php     # Real-time slot availability endpoint (GET)
│   ├── book_space.php       # Secure reservation creation endpoint (POST)
│   ├── cancel_booking.php   # Reservation cancellation endpoint (POST)
│   └── spaces.php           # Paginated space catalog endpoint (GET)
├── assets/
│   ├── css/
│   │   └── custom.css       # Design tokens, badges, and component styles
│   └── js/
│       └── app.js           # Modal handler, fetch client, real-time slots
├── classes/
│   ├── Auth.php             # Session management, bcrypt auth, RBAC guards
│   ├── Database.php         # PDO connection singleton & test double support
│   ├── Reservation.php      # Booking transactions with SELECT ... FOR UPDATE
│   ├── Slot.php             # Time slot model
│   ├── Space.php            # Study space catalog model & reviews
│   ├── Uploader.php         # File upload handler with finfo MIME verification
│   └── User.php             # User persistence model
├── database/
│   ├── init.php             # CLI database & user seeding script
│   └── schema.sql           # Complete DDL schema & baseline seeds
├── includes/
│   ├── config.sample.php    # Sample configuration template
│   ├── config.php           # Local environment configuration (git-ignored)
│   ├── header.php           # Global responsive navigation & CSRF meta tags
│   └── footer.php           # Shared footer & scripts
├── tests/
│   └── run_tests.php        # Comprehensive CLI automated test runner
├── uploads/
│   ├── .htaccess            # Script execution prevention rules
│   ├── avatars/             # User profile avatars (.gitkeep preserved)
│   └── spaces/              # Campus space images (.gitkeep preserved)
├── 404.php                  # Custom branded 404 page
├── dashboard.php            # Unified student & admin dashboard view
├── index.php                # Landing page & feature showcase
├── login.php                # Authentication view with remember-me
├── logout.php               # Session termination handler
├── profile.php              # Account settings & password update view
├── signup.php               # Student registration with domain validation
├── spaces.php               # Campus spaces directory & reservation modal
├── .gitignore               # Excludes config and uploads while preserving structure
├── .htaccess                # Root URL rewrite & security headers
└── README.md                # Project documentation
```

---

## License & Department Credits

Developed for the **Department of Software Engineering** at **Metropolitan University, Sylhet**.  
Built following strict software engineering principles: clean architecture, least privilege security, defensive programming, and responsive UI design.
