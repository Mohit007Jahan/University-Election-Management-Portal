# 🏛️ University Election Management Platform (UEMP)

[![PHP Version](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
[![Database](https://img.shields.io/badge/Database-PostgreSQL%20%7C%20SQLite-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)](https://postgresql.org)
[![Security](https://img.shields.io/badge/Security-Zero%20Knowledge%20%7C%20OTP-10B981?style=for-the-badge&logo=shield&logoColor=white)](#-security--cryptography-architecture)
[![License: Proprietary](https://img.shields.io/badge/License-Proprietary%20%7C%20All%20Rights%20Reserved-F43F5E?style=for-the-badge&logo=shield&logoColor=white)](LICENSE)

> **Secure, Transparent, Multi-Tenant Digital Electoral Engine for Higher Education Institutions.**

---

## 📋 Table of Contents
- [🌟 Key Features](#-key-features)
- [🛡️ Security & Cryptography Architecture](#-security--cryptography-architecture)
- [🎭 UI / UX Design System](#-ui--ux-design-system)
- [📁 Project Directory Architecture](#-project-directory-architecture)
- [🔑 System Accounts & Credentials](#-system-accounts--credentials)
- [🚀 Local Installation & Deployment Guide](#-local-installation--deployment-guide)
- [📜 License & Copyright](#-license--copyright)

---

## 🌟 Key Features

### 🏢 Multi-Tenant University Architecture
- Supports independent university portals with dynamic tenant routing and context switching.
- Data isolation across faculties, departments, batches, and candidate pools.

### 🔐 6-Digit Email Verification Code (OTP) Password Reset
- Modern password recovery flow requiring a 6-digit numeric verification code (OTP) sent via email.
- Time-bounded expiration (30 minutes) with local development notice support.
- Custom password toggle eye buttons (`👁️`) across all password input fields.

### 🎭 Flashing Logo Preloader & Animated UI System
- **Fullscreen Glassmorphic Preloader (`#uemp-preloader`):** Features the official UEMP logo with radial pulse ring keyframe animations during page loading.
- **Spring-Animated Glassmorphic Toasts (`UEMPToast`):** Non-intrusive notification banners with color-coded status accents and progress timer bars.
- **3D Pop & Bounce Dialog Modals (`UEMPModal`):** Replaces standard browser pop-ups with animated confirmation dialogs.

### 👥 Role-Based Access Control (RBAC)
- **Super Admin (`super_admin`):** Global system administration, tenant management, monitoring, and global analytics.
- **Election Commissioner (`election_commissioner`):** Institutional election oversight, commissioner user creation, audit reviews, debate scheduling, and result certification.
- **University Admin (`university_admin`):** Campus-level administration, student verification, election configuration, and announcements.
- **Student Voter (`student`):** Voter portal, candidate application submission, candidate campaign pages, peer messaging, voting booth, and digital ballot receipt tokens.

### 🗄️ Dual-Driver Database Resilience
- Connects seamlessly to PostgreSQL / Supabase as primary database.
- Automatic fallback to local SQLite (`database.sqlite`) if offline or host network is unreachable.

---

## 🛡️ Security & Cryptography Architecture

### Zero-Knowledge Ballot Decoupling
- Voter participation (`vote_logs`) is strictly separated from candidate choices (`votes`) via 64-character SHA-256 receipt tokens (`vote_receipts`).
- No administrator or commissioner can map a cast ballot back to a specific student identity.

### End-to-End Ballot Verifier Tool
- Dedicated public verifier page (`/auth/verify_receipt`) allowing voters to independently confirm that their ballot was correctly counted in the election tally.

### Security Hardening
- **Strict HTTP Headers:** `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Content-Security-Policy`, `Referrer-Policy`.
- **CSRF Protection:** Per-session cryptographic token validation on all state-changing POST requests.
- **Session Hijacking Prevention:** IP signature & User-Agent fingerprint verification with automatic termination on signature shift.
- **Password Encryption:** Industry-standard `bcrypt` hashing with configurable cost factors.

---

## 📁 Project Directory Architecture

```text
UEMP/
├── assets/                  # Public Static Assets
│   ├── css/
│   │   ├── admin.css        # Admin Panel Theme Styles
│   │   ├── auth.css         # Authentication Views Styling
│   │   └── styles.css       # Core Design Tokens, Preloader, Toast & Modal Styles
│   ├── images/              # Official Web Application Logos & Icons
│   │   ├── logo.png         # Custom Official UEMP Logo
│   │   ├── logo_192.png
│   │   └── logo_512.png
│   └── js/
│       └── main.js          # Core Frontend Utilities (UEMPToast, UEMPModal, Preloader)
├── config/                  # System Configuration
│   ├── app_config.php       # Environment Constants & System Limits
│   ├── database.php         # Dual-Driver Singleton Connection Manager (PostgreSQL + SQLite Fallback)
│   └── install.lock         # Installation Lock Sentinel File
├── controllers/             # MVC Controllers
│   ├── AdminController.php
│   ├── AuthController.php
│   ├── CommissionerController.php
│   ├── PagesController.php
│   ├── SuperAdminController.php
│   └── UserController.php
├── models/                  # Database Data Models
│   ├── Candidate.php
│   ├── Election.php
│   ├── Notification.php
│   └── User.php
├── views/                   # Template View Files
│   ├── admin/               # University Admin Dashboard Views
│   ├── auth/                # Login, Register, Forgot Password, Reset Password, & Verifier Views
│   ├── commissioner/        # Election Commissioner Oversight Views
│   ├── pages/               # Privacy Policy, Terms, Audit Registry, & Security Information Pages
│   ├── superadmin/          # Super Admin Master Panel Views
│   ├── templates/           # Shared Header & Footer Components
│   └── user/                # Student Voter Portal Views
├── Logo/                    # Original Branding Logo Assets
├── credentials.txt          # Exported System Accounts & Credentials Matrix
├── database.sql             # Full Database Schema & Initial Seed Data (PostgreSQL)
├── database.sqlite          # Pre-configured Local Fallback Database (SQLite)
├── helpers.php              # Global Utility Helper Functions (url(), esc(), log_audit(), etc.)
├── index.php                # Front Controller & Request Dispatcher
├── router.php               # Development PHP Server Router
└── README.md                # Project Documentation
```

---

## 🔑 System Accounts & Credentials

For full credential details, refer to [`credentials.txt`](file:///g:/GUB/UEMP/credentials.txt). All test accounts use the default password: `Password123!`

| Role | Name | Email / ID | Default Password | Access Level |
| :--- | :--- | :--- | :--- | :--- |
| **Super Admin** | MD Mohit Jahan Shuvo | `mohitjahan000@gmail.com` | `Password123!` | Global System Master |
| **Election Commissioner** | TEST Commissioner GUB | `comm_gub@test.com` | `Password123!` | Institutional Oversight |
| **University Admin** | TEST Admin GUB | `admin_gub@test.com` | `Password123!` | Campus Administrator |
| **Student Voter** | MD Mohit Jahan Shuvo | `mohitjahan@gmail.com` | `Password123!` | Student Voter |

---

## 🚀 Local Installation & Deployment Guide

### Prerequisites
- **PHP:** Version 8.1 or higher (with `pdo`, `pdo_pgsql`, and `pdo_sqlite` extensions enabled).
- **Web Server:** Apache, Nginx, or PHP Built-in Server.
- **Database:** PostgreSQL (or Supabase) or local SQLite.

### 1. Clone Repository
```bash
git clone https://github.com/your-username/UEMP.git
cd UEMP
```

### 2. Configure Database
Edit `config/app_config.php` to set your database credentials:
```php
define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'uemp');
define('DB_USER', 'postgres');
define('DB_PASS', 'your_password');
```

### 3. Import Database Schema
Import `database.sql` into your PostgreSQL database:
```bash
psql -h localhost -U postgres -d uemp -f database.sql
```

### 4. Launch Application
Run the built-in development server:
```bash
php -S 127.0.0.1:8000 router.php
```

Open your browser and navigate to:
```text
http://127.0.0.1:8000
```

---

## 📜 License & Copyright

**STRICT PROPRIETARY & CLOSED-SOURCE LICENSE**

Designed, engineered, and owned exclusively by **MD. MOHIT JAHAN SHUVO**.

Copyright (c) 2026 MD. MOHIT JAHAN SHUVO. All Rights Reserved.

> **NOTICE:** No person, organization, educational institution, or third party is granted permission to use, copy, modify, host, deploy, distribute, sublicense, or commercialize this software without prior explicit written permission directly from MD. MOHIT JAHAN SHUVO.

For licensing permissions or official inquiries, contact:
- **Author:** MD. MOHIT JAHAN SHUVO
- **Email:** `mohitjahan000@gmail.com`
