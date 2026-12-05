# EquipRent

Equipment rental web app (Core PHP + MySQL). Owners list equipment, customers browse and book it, admin manages users, owners, categories and logs.

## Requirements
- XAMPP (Apache + MySQL/MariaDB) with PHP 8+

## How to run
1. Copy this folder to `C:\xampp\htdocs\equiprent`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin and import, in this order:
   1. `sql/schema.sql` (creates the `equiprent` database and tables)
   2. `sql/seed.sql` (sample data)
   3. `sql/extras.sql`
4. Open http://localhost/equiprent/public/index.php

Database settings are in `config/db.php` (default XAMPP: user `root`, empty password).

## Test logins (password for all: `Password@123`)
| Role | Email |
|---|---|
| Admin | admin@equiprent.pk |
| Owner | ali.owner@equiprent.pk |
| Customer | zain@example.com |

## Folder structure
- `public/` pages (login, register, browse, book, dashboards, admin pages) and `assets/css/style.css`
- `src/` helper code (auth, helpers, icons)
- `templates/` shared header, footer and partials
- `sql/` database schema, sample data and extras
- `config/` database connection

## Features
- Roles: Admin, Owner, Customer
- Browse and search equipment, book with dates, cancel, return, review
- Owner: manage equipment, accept or reject bookings, view earnings
- Admin: manage users, owners, categories, bookings and activity logs
- Notifications, auto-expiry of old pending requests
