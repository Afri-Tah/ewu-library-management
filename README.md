# EWU Library Management System

A database-backed library management web application built for **CSE302 — Database Systems** at **East West University**. It covers the full lifecycle of a university library: book catalogue, member registration, borrowing and returns, and fine collection, with separate **Admin** and **Member** roles.

![PHP](https://img.shields.io/badge/PHP-8-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-InnoDB-4479A1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/License-Academic%20Project-lightgrey)

## Table of Contents

- [Overview](#overview)
- [Screenshots](#screenshots)
- [Features](#features)
- [Fine Policy](#fine-policy)
- [Tech Stack](#tech-stack)
- [Database Schema](#database-schema)
- [Project Structure](#project-structure)
- [Getting Started](#getting-started)
- [Upgrading an Existing Installation](#upgrading-an-existing-installation)
- [Demo Accounts](#demo-accounts)
- [Security](#security)
- [Team](#team)

## Overview

The system was designed from an ER model, normalised into a relational schema, and implemented as a PHP/MySQL application with full CRUD operations for every core entity. Librarians manage the catalogue, members and loans; members get self-service visibility into their own borrowing history and fines.

## Screenshots

### Login

![Login page](screenshots/login.png)

### Admin dashboard

Key figures, a borrowing trend with 7-day, 14-day, 30-day and 6-month views, and quick actions.

![Admin dashboard](screenshots/admin-dashboard.png)

### Admin dashboard insights

Fines collected versus outstanding (the paid amount is shown in the caption), borrows by category, a book-of-the-day picker, a live overdue list and recent activity.

![Admin dashboard insights](screenshots/admin-dashboard-insights.png)

### Book catalogue

A cover shelf with search. Clicking a cover opens a details pop-up with borrow, edit and delete actions for admins.

![Book catalogue](screenshots/books-shelf.png)

### Member dashboard

Current loans with due-date countdowns and live fines, at-a-glance counts, a fines summary and borrowing history.

![Member dashboard](screenshots/member-dashboard.png)

## Features

**Admin**

- Add, edit and delete books, with author, category and publisher references
- Upload a cover image or paste a cover URL for any book
- Add, edit and delete members (creates the login account and library profile together)
- Process borrowing and returns
- View and settle member fines
- Dashboard with borrowing trends, fine totals, category breakdown, overdue list and activity feed

**Member**

- Personal dashboard in the same style as the admin view, with a greeting and a one-line summary of loans and fines
- Currently borrowed books shown as cover cards with a due-date countdown ("Due in 3 days", "12 days overdue") and the live fine on late books
- At-a-glance counts: total borrowed, currently out and overdue
- Fines panel showing what is still owed today against what has been paid
- Borrowing history with return dates and fines
- Browse the catalogue

**System-wide**

- Role-based access control (Admin and Member)
- Session-based authentication with bcrypt-hashed passwords
- CSRF protection on every state-changing form
- Referential integrity enforced in the database (foreign keys, cascading deletes where appropriate)

## Fine Policy

The fine rate is **Tk 20 per day** for each day a book is kept past its due date.

| Situation | How the fine is calculated |
|---|---|
| Unpaid | From the due date up to **today**. It keeps growing until it is paid, even if the book has already been returned. |
| Paid | From the due date up to the **day it was paid**. The amount is then frozen and stored in `fines.paid_date`. |
| Returned on time | No fine. |

For example, a book due on 29 July and paid on 5 August costs 7 days × Tk 20 = **Tk 140**, and stays at Tk 140 regardless of when the record is viewed later. The calculation lives in one place (`compute_fine()` in `includes/functions.php`) and is shared by the Fines page and both dashboards, so the numbers always agree.

## Book Covers

The catalogue chooses a cover for each book in this order:

1. The cover uploaded by an admin (JPG, PNG or WEBP, up to 3 MB) or the image URL entered in Add/Edit Book
2. The published cover from [Open Library](https://openlibrary.org/), looked up by ISBN (requires an internet connection)
3. A generated cover showing the title and author

Uploaded files are saved to `uploads/covers/`, which must be writable by the web server. Script execution is disabled in that folder.

## Tech Stack

| Layer | Technology |
|---|---|
| Language | PHP 8 (procedural, `mysqli` with prepared statements) |
| Database | MySQL / MariaDB (InnoDB, foreign keys enforced) |
| Frontend | Server-rendered HTML, custom CSS, vanilla JavaScript (SVG charts, no libraries) |
| Local environment | XAMPP / WAMP |

## Database Schema

The schema has eight normalised tables.

| Table | Purpose |
|---|---|
| `users` | Login credentials and role (`Admin` / `Member`) |
| `members` | Library profile linked one-to-one with a `users` row |
| `books` | Catalogue entries, including the optional `cover_image` |
| `authors` | Book authors (1:N with `books`) |
| `categories` | Book categories (1:N with `books`) |
| `publishers` | Book publishers (1:N with `books`) |
| `borrows` | Loan records linking a member to a book |
| `fines` | Fine record for a borrow (1:1, weak entity), including `paid_date` |

The ER diagram and schema conversion notes are in the project report under `docs/`.

## Project Structure

```
ewu-library-management/
├── assets/
│   ├── css/
│   │   ├── style.css               # Global stylesheet and book shelf styles
│   │   └── dashboard.css           # Admin and member dashboard styles
│   ├── js/dashboard.js             # Dashboard charts and interactions
│   └── images/                     # Logo and imagery
├── includes/
│   ├── db_connect.php              # Database connection
│   ├── auth.php                    # Sessions, role guards, CSRF helpers
│   └── functions.php               # Fine calculation, cover handling, output helpers
├── uploads/covers/                 # Uploaded book covers (not tracked by Git)
├── screenshots/                    # Images used in this README
├── docs/                           # Project report
├── login.php / logout.php / index.php
├── admin_dashboard.php / member_dashboard.php
├── view_books.php / add_book.php / edit_book.php / delete_book.php
├── view_members.php / add_member.php / edit_member.php / delete_member.php
├── borrow_book.php / return_book.php / view_borrows.php
├── view_fines.php / pay_fine.php
├── header.php / footer.php
├── ewu_library.sql                 # Full schema and seed data
├── fix_member_delete.sql           # Adds ON DELETE CASCADE for members
├── migration_fines_and_covers.sql  # Upgrade script for existing databases
└── SECURITY.md                     # Security notes
```

## Getting Started

**Prerequisites:** a local stack with PHP 8+ and MySQL/MariaDB, for example [XAMPP](https://www.apachefriends.org/).

1. **Clone the repository** into your server's document root (for XAMPP, `C:\xampp\htdocs`):
   ```bash
   git clone https://github.com/Afri-Tah/ewu-library-management.git
   ```

2. **Create and import the database.** In phpMyAdmin, create a database named `ewu_library`, then import both files in this order:
   ```bash
   mysql -u root -p ewu_library < ewu_library.sql
   mysql -u root -p ewu_library < fix_member_delete.sql
   ```

3. **Check the connection settings** in `includes/db_connect.php`. The defaults match XAMPP (`root` with an empty password).

4. **Make sure `uploads/covers/` is writable** by the web server.

5. **Start Apache and MySQL**, then open:
   ```
   http://localhost/ewu-library-management/
   ```

## Upgrading an Existing Installation

If you already have an `ewu_library` database from an earlier version, run the migration once instead of re-importing:

```bash
mysql -u root -p ewu_library < migration_fines_and_covers.sql
```

It adds `fines.paid_date` and `books.cover_image`. Fines that were marked paid before the upgrade keep their original amount. A fresh import of `ewu_library.sql` already includes both columns.

## Demo Accounts

| Username | Password | Role |
|---|---|---|
| `admin` | `admin123` | Admin |
| `john` | `john123` | Member |
| `sarah` | `sarah123` | Member |
| `tanvir` | `tanvir123` | Member |

These accounts are for local testing only. Passwords are stored as bcrypt hashes. Change them before any real deployment.

## Security

- Prepared statements for every query that handles user input
- Bcrypt password hashing (`password_hash()` / `password_verify()`)
- Role-based route guards (`require_login()` / `require_admin()`) on every page
- CSRF tokens on all state-changing forms
- Output escaping to prevent XSS, including data passed to the dashboard scripts
- Transactional borrowing, returning and fine payment (`SELECT ... FOR UPDATE`) to prevent race conditions
- Uploaded covers are validated by image type and size, renamed on save, and stored in a folder where scripts cannot run

See [`SECURITY.md`](./SECURITY.md) for details.

## Team

| Name | Student ID | Contribution |
|---|---|---|
| Afrida Tahsin | 2024-3-60-114 | 40% |
| Nusrat Islam Tasmim | 2024-3-60-042 | 30% |
| Zannatul Hasan Roza | 2024-3-60-246 | 30% |

Developed for **CSE302 — Database Systems**, East West University.
