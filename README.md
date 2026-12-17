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

## Running in VS Code with Docker

Open this folder in **VS Code** (`code .`). Recommended extensions: **Docker** (`ms-azuretools.vscode-docker`) and **Dev Containers** (`ms-vscode-remote.remote-containers`).

> Note: This repository currently runs on native XAMPP/Apache and does not ship a `docker-compose.yml`. To containerize it locally, add a `docker-compose.yml` alongside the project (mounting into `/var/www/html/student-placement-system` so `BASE_URL` in `config/config.php` resolves automatically):

```yaml
services:
  app:
    image: php:8.5-apache
    ports:
      - "8080:80"
    volumes:
      - .:/var/www/html/student-placement-system
    command: bash -c "docker-php-ext-install pdo_mysql && apache2-foreground"
    depends_on:
      - db

  db:
    image: mariadb:10.4
    environment:
      MYSQL_ROOT_PASSWORD: root
      MYSQL_DATABASE: campushire_db
    ports:
      - "3306:3306"
```

1. **Update DB host/credentials** in `config/config.php` (`DB_HOST` → `db`, `DB_PASS` → `root`) and `database/migrate.php` (`$host` → `db`).
2. **Start containers & migrate** from the VS Code terminal:
   ```bash
   docker compose up -d
   docker compose exec app php /var/www/html/student-placement-system/database/migrate.php
   ```
3. **Open in browser:** `http://localhost:8080/student-placement-system/` (or `http://localhost/student-placement-system/` if running locally via XAMPP).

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
