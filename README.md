# Echoo — Used Textbook Marketplace

Echoo is a student textbook marketplace. You can browse and search books, save favorites, **buy a book through a demo checkout**, list your own books with photos, follow your orders and sales, and moderate everything as an admin. The whole site works in **English and Albanian (Shqip)**, in a **light or dark** theme.

It runs on a **real PHP + MySQL backend**. Accounts, listings, photos, favorites, orders and reports are stored on the server. The backend is built from the techniques of the **Advanced Web Design course, weeks Java 1 → Java 11** (see the course map below). Every backend file starts with a comment block that says **what** it does, **why**, which **course week** it comes from, and **where it connects**.

> **The chat was removed.** There are no messages between buyers and sellers any more. The `messages` table is dropped by the installer (`DROP TABLE IF EXISTS messages` in `01-schema.sql`), the `message.send` action is gone (the API answers 404), and the chat pages, styles and seed data were deleted. Buyers and sellers now meet through **orders**: the seller sees the buyer's contact details only after an order is placed.

> **One account for buying and selling.** There are no separate buyer and seller accounts. Every user can buy a book, and sell it again when the course is over, from one dashboard (`#/dashboard`). The only other account type is the admin. New accounts are always user accounts: a role sent by the browser is ignored, and no action can change a role. "Buyer" and "seller" below mean the two sides of one order.

## Run it on XAMPP

1. Put the project folder at `C:\xampp\htdocs\Echoo`.
2. In the XAMPP Control Panel start **Apache** and **MySQL**.
3. Install the database (once). Either:
   - open **http://localhost/Echoo/api/install.php** and press *Install Echoo*, or
   - run `C:\xampp\php\php.exe C:\xampp\htdocs\Echoo\backend\install.php`
4. Open **http://localhost/Echoo/**

The installer creates the `echoo` database, its tables, stored procedures and triggers, loads the demo catalog, and creates the private encryption key. In a database from an older version it also turns the separate buyer and seller accounts into user accounts and adds missing demo users (`install.php --upgrade` does only that). Running it again is safe; it never deletes your data (the only thing it drops is the old chat table). To start over with fresh demo data: `php backend\install.php --reset`.

If MySQL has a password on your machine, create `backend/config.local.php`:

```php
<?php return ['db' => ['user' => 'root', 'pass' => 'your-password']];
```

Bootstrap, icons and fonts load from CDNs, so the page needs an internet connection.

## Demo accounts

Use the demo buttons on **Log in**, or the following accounts. Each one has the password `echoo123`.

| Role | Email |
|---|---|
| User 1 | `leon@student.echoo` |
| User 2 | `arta@student.echoo` |
| User 3 | `dion@student.echoo` |
| Admin | `admin@echoo.test` |

## Look and feel: the café library

The palette is warm and bookish, like an old library café: cream paper, espresso brown, oxblood red, brass and bottle green. Headings use **Cormorant Garamond**, an old-style serif. Book covers look like leather and cloth bindings with gilt bands. The logo is a simple crest ("E" in a double ring) next to the name, in the header, footer and log-in page. Cards and panels share one soft 8px corner, the header has a single hairline, and book cards lift slightly on hover. All colors are CSS variables in `assets/css/theme.css`, which loads last.

### Light and dark mode

- The **moon/sun button** in the header switches the theme. The dark theme is a warm "reading room at night", not plain black.
- The first time you visit, Echoo follows your system setting (`prefers-color-scheme`).
- Your choice is saved in the `echoo_theme` cookie (or only in the session, see the cookie banner below). PHP prints it into `<html data-theme="…">` before the page is drawn, so the page never flashes the wrong theme.
- `admin.php` has the same switch at the bottom of its side menu.

### Cookie banner 🍪

- On the first visit a small card asks **"Cookies with your coffee?"**. Pressing **Accept cookies** makes cookies rain down the screen (drawn in CSS, some with a bite taken out). It is skipped if your system asks for reduced motion.
- The answer is stored in the `echoo_cookies` cookie for a year (`all` or `essential`), through the same `prefs.save` action as the language and theme.
- **Accept cookies:** the language and theme are kept in one-year cookies.
- **Only essentials:** those preference cookies are deleted, and the language and theme are kept in the session until the browser is closed. Login and the session still work, because they are essential.
- **Cookie settings** in the footer opens the banner again, showing your current choice.

### English / Albanian

- The **EN | SQ switch** in the header changes the language at once, without reloading. It is saved in the `echoo_lang` cookie (or the session).
- Every text is written in English in the code. `backend/data/translations-sq.json` holds the Albanian version (about 900 texts). PHP (`echoo_t()`) and JavaScript (`t()` in `assets/js/i18n.js`) both read this one file.
- Prices and dates follow the language: `€12.50` / `12,50 €`, `24 December 2026` / `24 dhjetor 2026`. The Albanian month names are in `ECHOO_CALENDAR` (PHP) and `i18n.js`, because browsers don't all have Albanian date data.
- Server messages, form errors, the 🔔 notices (`notices.txt` / `notices-sq.txt`), receipts and `admin.php` are translated too.

## Buying a book (demo payment)

On a book page, **Buy now** opens `#/checkout/<book id>`. The checkout has three steps:

1. **Your details:** name, email and phone.
2. **How it reaches you:** free pickup on campus (library, café or faculty desk), or delivery to your door for €3.00.
3. **Payment:** a card, or cash at pickup.

> **This is a demo. No real money moves, and real cards are refused.** Only the test numbers below are accepted:

| Card number | Result |
|---|---|
| `4242 4242 4242 4242` (Visa) | paid |
| `5555 5555 5555 4444` (Mastercard) | paid |
| `3782 822463 10005` (American Express, 4-digit code) | paid |
| `4000 0000 0000 0002` | declined, HTTP 402 |
| `4000 0000 0000 9995` | insufficient funds, HTTP 402 |

Use any future expiry date and any 3-digit code. The **"Use the test card"** button fills the form for you.

What happens on the server:

- `echoo_validate_checkout()` checks every field. The card number goes through a **Luhn check**, the expiry must be in the future, and Amex needs 4 digits.
- Only the card **brand and last 4 digits** are stored. The full number and the security code are never saved or logged.
- The buyer's phone and address are stored **encrypted** (AES-256-GCM).
- The trigger `trg_orders_ai` marks the book **Sold** (card) or **Reserved** (cash).
- A **PDF receipt** is written to `backend/storage/receipts/<ref>.pdf`. Only the buyer, the seller or an admin can download it, through `api/receipt.php?ref=…`. The download re-writes it first, so it always shows the order's current status (paid, completed, cancelled) in the language of whoever downloads it.
- The PDF is made without any library: `EchooPdf` in `backend/lib/files.php` writes the PDF objects, the built-in Helvetica and Times fonts, and the byte-offset table by hand. The page is A5 with a double brass frame, a crest, the amounts in a ruled table, and a demo note. Long titles and addresses are shortened to two lines with "…".

After paying, the buyer sees a confirmation page with the receipt. **My orders** (`#/orders`) lists purchases and sales:

- The seller can **mark an order as handed over** (Completed: the book is Sold) or **cancel** it (the book goes back on the shelf).
- The buyer can cancel a cash order that is still pending.
- `trg_orders_au` changes the book's status automatically, and the change is written to the audit history.

## What PHP does and what JavaScript does

- **PHP:** builds the first page (`index.php` and its components, with the state embedded), checks who is logged in, validates everything, runs search, filters and sorting in MySQL, takes demo payments, writes receipts, translates, computes the admin numbers, and stores data, photos and encrypted contact details.
- **JavaScript:** draws the pages from the data PHP sends, switches pages without reloading (`#/explore`, `#/book/b-001`, `#/checkout/b-001`), formats the card number while you type, previews photos before upload, switches language and theme, and sends each click to `api/index.php`.

## Admin page

Echoo has two admin views. Log in with the Admin demo account (`admin@echoo.test` / `echoo123`) to use either.

- **`#/admin`:** the quick JavaScript dashboard for everyday moderation.
- **`admin.php`:** the full admin page, written in plain PHP with HTML forms. The admin check runs before any HTML is sent: visitors are redirected to the login page, and students get a 403. Every form carries a CSRF token, and after each change the page redirects, so a refresh can't send the form twice.

`admin.php` has seven tabs:

| Tab | What it does | Course week |
|---|---|---|
| Overview | Stats from `sp_marketplace_stats` (now with orders and demo revenue), the last 7 days, the latest changes | Java 5, 6 |
| Orders | Every order: reference, book, buyer, seller, total, card brand + last 4, status, receipt. Filter by status. Read-only | Java 5, 9 |
| Listing history | Everything the triggers recorded in `audit_books` (old → new price and status). Filter by added / edited / deleted, 20 per page | Java 6, 9 |
| Students | Listing counts, **Block / Unblock**. A blocked student is logged out, can't log in, and their books are hidden | Java 8 |
| Reports | Open and resolved reports: Resolve or Remove listing | Java 8 |
| Subjects | Add or remove subjects (books move to "Other subjects") | Java 9 |
| Universities | The universities and schools students pick from (list from `sp_university_list`, with book and student counts). **Add** one, **Keep** one a seller typed, **Rename or merge** (renaming to a name already on the list merges the two and moves their books), **Remove** once no book uses it. A badge counts the new ones to check | Java 5, 6, 9 |

It also has a side menu built from an array, with `aria-current`, a breadcrumb, and the language/theme switch (Java 11).

### Universities: the admin's list, fed by the students

- The book, sign-up and profile forms suggest universities from the list as you type (`<datalist>`), so most students pick an existing name.
- A seller can still type a university that isn't on the list. Saving the book adds it automatically: the triggers `trg_books_ai_university` / `trg_books_au_university` insert it with `reviewed = 0`, and it shows up in admin → Universities as **To check**.
- Typed names are tidied before saving: extra spaces are removed, and a name that matches one on the list in a different case ("university of tirana") is saved with the list's spelling ("University of Tirana"). The `UNIQUE` name with a case-insensitive collation means the list can never hold both.
- Only checked names are suggested, so a typo isn't offered to the next student. The Explore filter and the UNIVERSITIES menu still list every university that has books for sale.

## Header menus

**LEVELS**, **UNIVERSITIES** and **CONDITION** open a dropdown:

- **left:** a list of options with their book counts;
- **middle:** the classes or subjects for the selected option, and what each condition means;
- **right:** a real featured book.

Pointing at an option switches the content. The Explore page title names the active filter ("Books in *Good* condition"), and each filter has a removable chip. The account menu, the mobile ☰ menu and the dashboard side menus are built by PHP from `echoo_site_menu($role)` in `backend/lib/menu.php`, so each role sees only its own links (everyone logged in: Dashboard, Favorites, My orders, My profile; users also: Explore books, My listings, Add a book; admins also: Admin console).

## Responsiveness and motion

- **Layout.** Every section shares one content width (up to 1320px) and the same side gutters as the header.
- **Phones and tablets.** No page scrolls sideways. From 1050px down, the header uses the ☰ menu, which also holds the language and theme switches. The checkout stacks into one column with the summary on top.
- **Motion.** Pages glide in when you change page, and sections fade up as you scroll. The theme change fades softly. If the system asks for reduced motion, all of it is switched off.

## How a click reaches the database

```
browser (assets/js)                     server (PHP)                          MySQL
main.js ─ act('order.create', data) ─▶ api/index.php  (router)
                                     ├─ routes.php: does the action exist? GET/POST? who may use it?
                                     ├─ auth.php:   session, CSRF token, logged-in user, role, language
                                     ├─ validate.php: clean + check every field (Luhn, expiry, whitelists)
                                     └─ actions.php: echoo_action_order_create() ──▶ INSERT orders
                                          ├─ crypto.php: encrypt phone + address        └─ trg_orders_ai → books.status
                                          └─ files.php:  write the PDF receipt                └─ audit_books
       ◀── JSON { ok, message, state } ◀── repository.php: echoo_build_state()
views.js redraws the page from the new state (in the chosen language)
```

## Course map: where each week lives

| Week | Topic | Used in Echoo for | Files |
|---|---|---|---|
| **Java 1** | Intro to advanced web design, XAMPP, PHP basics | The whole site runs on XAMPP (Apache + PHP + MySQL). Variables, operators, conditions, `htmlspecialchars`: initials, slugs, IDs, money formatting, safe HTML output | `backend/lib/helpers.php`, `index.php` |
| **Java 2** | `include`/`require`, file handling (open → read → close) | `index.php` is assembled from `components/*.php`. One bootstrap `require`s the backend. Site notices are read line by line with `fopen` / `fgets` / `fclose` from `notices.txt` (or `notices-sq.txt` in Albanian). The receipt download opens the PDF with `fopen(…, 'rb')`, sends it piece by piece with `fread`, and closes it | `index.php`, `components/*.php`, `backend/bootstrap.php`, `backend/lib/files.php`, `api/receipt.php` |
| **Java 3** | Multidimensional arrays, date and time | Building the state object; `ECHOO_CALENDAR` (English/Albanian months and days); pickup points and demo cards; the 7-day charts grouped by local day; card expiry checked against today's date; order and receipt dates | `backend/lib/helpers.php`, `backend/lib/validate.php`, `backend/lib/repository.php` |
| **Java 4** | Creating and writing files, file upload | Book and profile photos: size limit, real-MIME check with `finfo`, random names, private storage. **PDF receipts** are built byte by byte (`EchooPdf`), created with `fopen(…, 'wb')`, written under a `flock` lock (checking that every byte was written), and served only to the buyer, seller or admin | `backend/lib/files.php`, `api/image.php`, `api/receipt.php` |
| **Java 5** | MySQL, PDO, stored procedures | Explore search, filters and sort run as one prepared query. Procedures: `sp_find_user_by_email`, `sp_category_counts`, `sp_marketplace_stats`, `sp_count_user_listings` (OUT), **`sp_user_orders`**, **`sp_seller_revenue`** (OUT: sales + revenue), **`sp_university_list`** (admin → Universities) | `backend/sql/02-procedures.sql`, `backend/lib/db.php`, `backend/lib/repository.php` |
| **Java 6** | MySQL triggers, automatic change history | `trg_books_ai/au/ad` log every listing change in `audit_books`. **`trg_orders_ai`** reserves or sells the book when an order is placed, **`trg_orders_au`** puts it back on the shelf when an order is cancelled; both changes land in the history. **`trg_books_ai_university` / `trg_books_au_university`** put a university a seller typed on the admin's list for review. Emails are lowercased automatically | `backend/sql/03-triggers-audit.sql`, `admin.php` (Listing history) |
| **Java 7** | Cookies, encryption/decryption | Cookies: remember-me (hashed token), **`echoo_lang`** and **`echoo_theme`** (HttpOnly, SameSite=Lax), and the **cookie banner** (`echoo_cookies`): accepting keeps the preferences in cookies, "only essentials" deletes them and keeps the values in the session. Setting and deleting cookies with `setcookie` (a past date deletes). Passwords are hashed. The buyer's **phone and address are encrypted** with AES-256-GCM and decrypted only for the seller and the buyer | `backend/lib/auth.php`, `backend/lib/crypto.php`, `backend/lib/actions.php` |
| **Java 8** | Sessions, SQL injection | Server-side login, 30-minute idle timeout, role re-checked on every request, CSRF token on every POST. Every query is prepared; the `LIKE` search escapes `%` and `_` | `backend/lib/auth.php`, `backend/lib/db.php`, `api/index.php` |
| **Java 9** | Filters, advanced filters | Every form and every Explore filter is checked with `filter_var` / `filter_var_array`. Advanced filters: `FILTER_CALLBACK` for the **Luhn card check**, `FILTER_VALIDATE_REGEXP` for expiry, code, postcode and pickup point, whitelists for statuses, language and theme | `backend/lib/validate.php` |
| **Java 10** | Errors and exceptions | Custom exceptions carry their status code: `EchooHttpException` (404 not found, 409 already sold…), `EchooValidationException` 422 with field messages, **`EchooPaymentException` 402** with the decline reason. Warnings become exceptions. The private log records metadata only, never card data | `backend/lib/errors.php`, `api/index.php`, `backend/storage/logs/echoo.log` |
| **Java 11** | Dynamic menus and navigation | Header, account, mobile and dashboard menus come from `echoo_site_menu($role)`, translated, with live counts (open orders). One list of actions with an audience (public, auth, user, admin) drives both permissions and `state.allowedActions` | `backend/lib/menu.php`, `backend/routes.php`, `admin.php` |
| *Extra* | Testing, HTTP status codes, hosting | Health check, security headers, `.htaccess` protection, release checklist, CLI and HTTP tests | `api/health.php`, `.htaccess`, `backend/tests/*` |

## Files

```
Echoo/
├─ index.php                 builds the first page in PHP: session, language, theme, state, components
├─ admin.php                 full admin page in plain PHP (overview, orders, history, students, reports, subjects)
├─ .htaccess                 security headers, hides .git and secret file types
├─ components/               page pieces that index.php includes with require (403 if opened directly)
│  ├─ head.php               <head>: <html lang data-theme>, fonts, Bootstrap, CSS
│  ├─ noscript-catalog.php   book list printed by PHP for visitors without JavaScript
│  └─ footer.php             toast area, embedded state + Albanian dictionary JSON, main.js
├─ api/                      PUBLIC entry points (the only PHP the browser calls)
│  ├─ index.php              the router for every action
│  ├─ image.php              serves uploaded photos from private storage
│  ├─ receipt.php            downloads an order's PDF receipt (buyer, seller or admin only)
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
│  ├─ data/                  seed.json, notices.txt, notices-sq.txt, translations-sq.json
│  ├─ tests/                 qa.php (unit + DB tests), http-test.php (live HTTP tests)
│  └─ storage/               created by the installer: uploads/, receipts/, logs/, keys/, backups/ (git-ignored)
└─ assets/
   ├─ js/api.js              fetch() + CSRF token handling
   ├─ js/store.js            the page's copy of the server state
   ├─ js/i18n.js             t(), plural(), money and date formatting in English / Albanian
   ├─ js/main.js             routing, buttons, forms, checkout, language + theme → act('<action>')
   ├─ js/views.js            page templates (every text goes through t())
   ├─ js/data.js             original sample data (now only the source of seed.json)
   ├─ js/motion.js           page-enter and scroll-reveal animations, count-up numbers
   └─ css/                   style, buyer, seller, admin, polish, theme (palette + dark mode, loads last); admin-page.css = admin.php
```

## Test it

```
C:\xampp\php\php.exe backend\tests\qa.php
C:\xampp\php\php.exe backend\tests\http-test.php http://localhost/Echoo/
```

- **`qa.php` (122 checks):** validation (including the checkout, Luhn, expiry and card codes), demo payments (approved, declined, brand + last 4 only), translations and Albanian formatting, menus, routes (chat gone), files and PDF receipts (a valid PDF whose byte-offset table points at every object, English and Albanian, the full card number never appears), the cookie-banner answer, the university list (the trigger adds a typed university for review, no duplicates in another case, Keep, merge, removal refused while books use it), encryption and a tamper test. It also tests the MySQL search, the stored procedures, the order triggers (reserve, cancel, sell), the admin overview and SQL injection. The database part runs inside a transaction that is rolled back, so your data is untouched.
- **`http-test.php` (35 checks):** the live site's status codes 200, 303, 401, 402, 403, 404, 405, 409 and 422. It includes the declined card, a mistyped card, buying your own book, the cookie banner (no preference cookies before consent, cookies after "Accept", deleted again with "Only essentials") private receipts, a student trying to add a university (403), and role switching being gone (404). It never creates an order.

## Troubleshooting

- **"Echoo needs its server"** appears on the page. Apache or MySQL isn't running, or the installer hasn't been run yet. Open `http://localhost/Echoo/api/health.php` to see which one.
- **Photos won't upload.** In `C:\xampp\php\php.ini`, make sure `extension=fileinfo` is enabled, then restart Apache.
- **The page still shows old styles or texts.** Do a hard refresh (Ctrl + F5). The CSS and JS file versions are set in `components/head.php` and `components/footer.php`.
- **What went wrong?** Look in `backend/storage/logs/echoo.log`. It records the error type, the file and the line, never passwords, card numbers or SQL.

## Before real hosting

Do all of the following before putting Echoo on a real server:

- Set `'environment' => 'production'` and use HTTPS.
- Create a dedicated MySQL user with a strong password. Do not use `root`.
- Move `backend/` outside the public web folder if the host allows it.
- Delete `api/install.php`.
- Keep the demo checkout. Taking real payments needs a real payment provider (and its own security rules), not a form on this site.
- Back up the database and test restoring it once.

`backend/tests/qa.php` reports the items that are still missing.
