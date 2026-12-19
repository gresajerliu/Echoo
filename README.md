# Echoo — Used Textbook Marketplace

Echoo is a student textbook marketplace: browse and search books, save favorites, message sellers, list your own books with photos, and moderate everything as an admin.

It now has a **real PHP + MySQL backend**. Accounts, listings, photos, favorites, messages and reports are stored on the server and shared by everyone, instead of living in one browser's `localStorage`. The backend is built from the techniques of the **Advanced Web Design course, weeks Java 1 → Java 12** (see the map below). Every backend file starts with a comment block that says **what** it does, **why**, which **course week** it comes from, and **where it connects**.

## Run it on XAMPP

1. Put the project folder at `C:\xampp\htdocs\Echoo`.
2. In the XAMPP Control Panel start **Apache** and **MySQL**.
3. Install the database (once). Either:
   - open **http://localhost/Echoo/api/install.php** and press *Install Echoo*, or
   - run `C:\xampp\php\php.exe C:\xampp\htdocs\Echoo\backend\install.php`
4. Open **http://localhost/Echoo/**

The installer creates the `echoo` database, its tables, stored procedures and triggers, loads the demo catalog, and creates the private encryption key. Running it again is safe; it never deletes data. To start over with fresh demo data: `php backend\install.php --reset`.

If MySQL has a password on your machine, create `backend/config.local.php`:

```php
<?php return ['db' => ['user' => 'root', 'pass' => 'your-password']];
```

Bootstrap, icons and fonts load from CDNs, so the page needs an internet connection.

## Demo accounts

Use the demo buttons on **Log in**, or the following accounts. Each one has the password `echoo123`.

| Role | Email |
|---|---|
| Buyer | `leon@student.echoo` |
| Seller | `arta@student.echoo` |
| Admin | `admin@echoo.test` |

## What PHP does and what JavaScript does

- **PHP:** builds the first page (`index.php` and its components, with the state embedded), checks who is logged in, validates everything, runs search, filters and sorting in MySQL, computes the admin numbers, and stores data, photos and encrypted messages.
- **JavaScript:** draws the pages from the data PHP sends, switches pages without reloading (`#/explore`, `#/book/b-001`), previews photos before upload, and sends each click to `api/index.php`.

## Admin page

Echoo has two admin views. Log in with the Admin demo account (`admin@echoo.test` / `echoo123`) to use either.

- **`#/admin`:** the quick JavaScript dashboard for everyday moderation.
- **`admin.php`:** the full admin page, written in plain PHP with HTML forms. The admin check runs before any HTML is sent: visitors are redirected to the login page, and buyers and sellers get a 403. Every form carries a CSRF token, and after each change the page redirects so a refresh can't send the form twice.

`admin.php` has five tabs:

| Tab | What it does | Course week |
|---|---|---|
| Overview | Stats from `sp_marketplace_stats`, the last 7 days, the latest changes | Java 5, 6 |
| Listing history | Everything the triggers recorded in `audit_books` (old → new price and status), filter by added / edited / deleted, 20 per page | Java 6, 9 |
| Students | Listing counts, **Block / Unblock**. A blocked student is logged out, can't log in, and their books are hidden | Java 8 |
| Reports | Open and resolved reports: Resolve or Remove listing | Java 8 |
| Subjects | Add or remove subjects (books move to "Other subjects") | Java 9 |

It also has a side menu built from an array, with `aria-current`, and a breadcrumb (Java 11).

## Header menus

**LEVELS**, **UNIVERSITIES** and **CONDITION** open a dropdown, like the "Tekstet" reference app:

- **left:** a list of options with their book counts;
- **middle:** the classes or subjects for the selected option, and what each condition means;
- **right:** a real featured book.

Pointing at an option switches the content. Only the nav item that matches the current page is underlined. The Explore page title names the active filter ("Books in *Good* condition"), and each filter has a removable chip.

## Design, responsiveness and motion

`assets/css/polish.css` loads last and refines the original styles. `assets/js/motion.js` runs after every page draw.

- **Layout.** Every section shares one content width (up to 1320px) and the same side gutters as the header, so wide screens no longer have a gap or a narrow middle column.
- **Home page.** It is built from real data and follows the layout of the "Tekstet" reference app: a tighter hero, a full-width shelf (hover a spine to see its title and price; swipe on phones and tablets), a Levels section, real numbers in the stats strip, and a green seller panel.
- **Phones and tablets.** No page scrolls sideways. From 1050px down, the header uses the ☰ menu, which now has My dashboard, Messages, My profile and Log out. The Explore filters fold behind a "Show filters" button, and "How it works" stacks.
- **Motion.** Pages glide in when you change page. Sections fade up as you scroll, with their cards one by one. Shelf spines rise in, hover lifts cards and books, numbers count up, and the header gets a shadow when you scroll. If the system asks for reduced motion, all of it is switched off.

## How a click reaches the database

```
browser (assets/js)                     server (PHP)                          MySQL
main.js ─ act('book.save', data) ─▶ api/index.php  (router)
                                     ├─ routes.php: does the action exist? GET/POST? who may use it?
                                     ├─ auth.php:   session, CSRF token, logged-in user, role
                                     ├─ validate.php: clean + check every field
                                     └─ actions.php: echoo_action_book_save() ──▶ INSERT/UPDATE books
                                                                                  └─ triggers → audit_books
       ◀── JSON { ok, message, state } ◀── repository.php: echoo_build_state()
views.js redraws the page from the new state
```

## Course map: where each week lives

| Week | Topic | Used in Echoo for | Files |
|---|---|---|---|
| **Java 1** | PHP basics, variables, operators, conditions, `htmlspecialchars` | Initials, slugs, IDs, safe HTML output | `backend/lib/helpers.php` |
| **Java 2** | `include`/`require`, reusable components, reading `.txt` files | `index.php` is assembled from `components/head.php`, `noscript-catalog.php` and `footer.php`. One bootstrap loads the backend. Site notices are read from a text file and shown in the 🔔 menu | `index.php`, `components/*.php`, `backend/bootstrap.php`, `backend/lib/files.php`, `backend/data/notices.txt` |
| **Java 3** | Arrays, multidimensional arrays, date/time | Building the state object; the admin dashboard's 7-day chart, grouped by local day; ISO dates for JavaScript | `backend/lib/helpers.php`, `backend/lib/repository.php` |
| **Java 4** | Writing files, file upload, private folder | Book and profile photos: size limit, real-MIME check with `finfo`, random names, private storage, served by a script | `backend/lib/files.php`, `api/image.php` |
| **Java 5** | MySQL, PDO, prepared statements, stored procedures | All data in MySQL; Explore search, filters and sort run as one prepared query; `sp_find_user_by_email`, `sp_category_counts`, `sp_marketplace_stats`, `sp_count_user_listings` (OUT) | `backend/sql/01-schema.sql`, `02-procedures.sql`, `backend/lib/db.php` |
| **Java 6** | Triggers, audit table, OLD/NEW | Every listing insert, update and delete is logged in `audit_books`, which also feeds the admin "Listing activity" chart. Emails are lowercased automatically | `backend/sql/03-triggers-audit.sql`, `api/index.php?action=admin.audit` |
| **Java 7** | Cookies, `password_hash`, AES-256-GCM, integrity | Remember-me cookie (hashed token). Passwords are hashed. Chat messages are **encrypted in the database** | `backend/lib/auth.php`, `backend/lib/crypto.php` |
| **Java 8** | Sessions, login/logout, roles, CSRF, SQL injection | Server-side login, 30-minute idle timeout, role re-checked on every request, CSRF token on every POST, safe `LIKE` search with escaped `%` and `_` | `backend/lib/auth.php`, `api/index.php` |
| **Java 9** | PHP filters and validation | Every form and every Explore filter is checked on the server (`filter_var`, whitelists, Unicode names) | `backend/lib/validate.php` |
| **Java 10** | Errors and exceptions, logging | Custom exceptions → correct status codes. Warnings become exceptions. The private log records metadata only | `backend/lib/errors.php`, `backend/storage/logs/echoo.log` |
| **Java 11** | Dynamic menus and navigation by role | One list of actions with an audience (public, auth, seller or admin) drives both permissions and `state.allowedActions` | `backend/routes.php`, `backend/lib/menu.php` |
| **Java 12** | Testing, HTTP status codes, hosting | Health check, security headers, `.htaccess` protection, release checklist, CLI and HTTP tests | `api/health.php`, `.htaccess`, `backend/.htaccess`, `backend/tests/*` |

## Files

```
Echoo/
├─ index.php                 builds the first page in PHP: session, state, components
├─ admin.php                 full admin page in plain PHP (history, students, reports, subjects)
├─ .htaccess                 security headers, hides .git and secret file types
├─ components/               page pieces that index.php includes with require (403 if opened directly)
│  ├─ head.php               <head>: title, fonts, Bootstrap, CSS
│  ├─ noscript-catalog.php   book list printed by PHP for visitors without JavaScript
│  └─ footer.php             toast area, embedded state JSON, main.js
├─ api/                      PUBLIC entry points (the only PHP the browser calls)
│  ├─ index.php              the router for every action
│  ├─ image.php              serves uploaded photos from private storage
│  ├─ health.php             {"status":"ok"} or 503
│  └─ install.php            one-click installer (localhost only)
├─ backend/                  PRIVATE: Apache returns 403 for everything in here
│  ├─ .htaccess              "Require all denied"
│  ├─ config.php             DB login, session times, environment
│  ├─ bootstrap.php          loads config + all of lib/
│  ├─ routes.php             list of all actions and who may use them
│  ├─ install.php            creates the DB, imports the SQL, seeds demo data, creates the key
│  ├─ lib/                   errors, http, helpers, files, db, crypto, auth, validate, menu, repository, actions
│  ├─ sql/                   01-schema, 02-procedures, 03-triggers-audit
│  ├─ data/                  seed.json (demo data), notices.txt
│  ├─ tests/                 qa.php (unit + DB tests), http-test.php (live HTTP tests)
│  └─ storage/               created by the installer: uploads/, logs/, keys/ (git-ignored)
└─ assets/
   ├─ js/api.js              fetch() + CSRF token handling
   ├─ js/store.js            the page's copy of the server state
   ├─ js/main.js             routing, buttons, forms → act('<action>')
   ├─ js/views.js            page templates (unchanged look; no filtering or fake numbers)
   ├─ js/data.js             original sample data (now only the source of seed.json)
   ├─ js/motion.js           page-enter and scroll-reveal animations, count-up numbers
   └─ css/                   styles (polish.css = layout, responsiveness and motion; admin-page.css = admin.php)
```

## Test it

```
C:\xampp\php\php.exe backend\tests\qa.php
C:\xampp\php\php.exe backend\tests\http-test.php http://localhost/Echoo/
```

`qa.php` runs 61 checks: validation, helpers, menu rules, encryption and a tamper test, plus the MySQL search, stored procedures, triggers, the admin overview and SQL injection. The database part runs inside a transaction that is rolled back, so your data is untouched. `http-test.php` checks the live site's status codes: 200, 303, 401, 403, 404, 405 and 422 (17 checks).

## Troubleshooting

- **"Echoo needs its server"** appears on the page. Apache or MySQL isn't running, or the installer hasn't been run yet. Open `http://localhost/Echoo/api/health.php` to see which one.
- **Photos won't upload.** In `C:\xampp\php\php.ini`, make sure `extension=fileinfo` is enabled, then restart Apache.
- **What went wrong?** Look in `backend/storage/logs/echoo.log`. It records the error type, the file and the line, never passwords or SQL.

## Before real hosting (Java 12 checklist)

Do all of the following before putting Echoo on a real server:

- Set `'environment' => 'production'` and use HTTPS.
- Create a dedicated MySQL user with a strong password. Do not use `root`.
- Move `backend/` outside the public web folder if the host allows it.
- Delete `api/install.php`.
- Back up the database and test restoring it once.

`backend/tests/qa.php` reports the items that are still missing.
