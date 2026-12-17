# CampusHire — Student Placement Management System

A centralized college placement portal built with **PHP 8.5+ (PDO)**, **MySQL / MariaDB**, and **vanilla CSS3/JS**. It connects **Students**, **Companies**, and the **Placement Cell (Admin)** across the full campus recruitment lifecycle.

## Key Capabilities

- **Students:** Profile & PDF resume uploads, automated eligibility checks (CGPA, branch, batch, backlogs), drive discovery, 5-stage application tracking, interview schedules, and offer acceptance (accepting an offer freezes further applications).
- **Companies / Recruiters:** Profile & logo management, placement drive CRUD (requires admin approval before publishing), applicant shortlisting/rejection, interview scheduling, and offer management.
- **Placement Cell / Admin:** Company approval queue, student/drive/application/interview/placement oversight, analytics with CSV exports, and contact message inbox.

## Project Structure

```text
├── admin/          # Admin console pages & CSV report exports
├── company/        # Recruiter portal & drive management
├── student/        # Student portal, eligibility & applications
├── controllers/    # Auth, Admin, Company, Student, Drive, Application, Placement logic
├── config/         # App config, PDO singleton, shared helpers
├── database/       # schema.sql, seed.sql, migrate.php
├── includes/       # Auth guards & shared UI partials (navbar, sidebar, stepper)
├── assets/         # Design tokens CSS, base/component styles, JS
└── uploads/        # Resumes, logos, and avatars (script execution blocked)
```

## Local Setup (XAMPP)

1. **Prerequisites:** [XAMPP](https://www.apachefriends.org/) with **PHP 8.5+** (PDO MySQL enabled) and **MySQL / MariaDB** running.
2. **Place project in web root:** Clone or copy this repository to `htdocs/student-placement-system` (so `BASE_URL` in `config/config.php` resolves automatically).
3. **Start Apache and MySQL** from the XAMPP Control Panel.
4. **Configure database credentials** (if your MySQL `root` user has a password, update `DB_PASS` in `config/config.php` and `$pass` in `database/migrate.php`).
5. **Run migrations & seed data:**
   ```bash
   php database/migrate.php
   ```
6. **Open in browser:** `http://localhost/student-placement-system/`

## Seeded Demo Accounts (`Login.csv`)

| Role | Email | Password |
|---|---|---|
| Admin | `admin@campushire.edu` | `Password@123` |
| Company (Approved) | `recruiter@techcorp.com` | `Password@123` |
| Company (Pending) | `hiring@nextgenrobotics.com` | `Password@123` |
| Student | `aarav.sharma@college.edu` | `Password@123` |
| Student | `rohan.verma@college.edu` | `Password@124` |

## Documentation

- [Product Requirements (PRD)](Student_Placement_Management_System_PRD.md)
- [Technical Reference (TRD)](Student_Placement_Management_System_TRD.md)
- [Design System](DESIGN.md)
