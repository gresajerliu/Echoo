-- =====================================================================
-- ECHOO · 01-schema.sql  — the database and all tables
-- ---------------------------------------------------------------------
-- WHAT:  Creates the `echoo` database and every table the marketplace
--        needs: users, categories (subjects), universities, books, book
--        photos, favorites, recently viewed books, orders (checkout),
--        reports, and "remember me" tokens.
-- WHY:   Before this, everything lived in the browser's localStorage, so
--        each visitor saw their own private copy and nothing was shared.
--        A real MySQL database lets every student see the same listings.
-- COURSE: Java 5 (MySQL database + tables, imported through phpMyAdmin or
--        the installer) and Java 8 (a users table that stores only a
--        password HASH, never the password itself).
-- CONNECTS TO:
--        * backend/install.php runs this file first (then 02, 03).
--        * backend/lib/db.php opens the PDO connection to this database.
--        * backend/lib/repository.php reads and writes these tables.
-- NOTES:  IDs are short text keys such as 'u-arta' or 'b-001' so they
--        match the IDs the frontend (assets/js) already uses.
--        Every statement ends with ";" on its own line end, so the
--        installer can split the file safely (same rule as Java 5/6:
--        no DELIMITER needed).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS echoo
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE echoo;

-- Subjects shown on the Categories page and in the book form.
CREATE TABLE IF NOT EXISTS categories (
  id          VARCHAR(60)  NOT NULL PRIMARY KEY,
  name        VARCHAR(80)  NOT NULL,
  icon        VARCHAR(60)  NOT NULL DEFAULT 'bi-journal-bookmark',
  sort_order  INT          NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Students and admins. password_hash comes from PHP password_hash()
-- (Java 8) — the plain password is never stored anywhere.
-- role: every user can buy AND sell; only admins are different.
-- (install.php --upgrade converts the older buyer / seller accounts.)
CREATE TABLE IF NOT EXISTS users (
  id            VARCHAR(40)  NOT NULL PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('user','admin') NOT NULL DEFAULT 'user',
  university    VARCHAR(150) NOT NULL DEFAULT '',
  faculty       VARCHAR(150) NOT NULL DEFAULT '',
  program       VARCHAR(150) NOT NULL DEFAULT '',
  bio           VARCHAR(600) NOT NULL DEFAULT '',
  initials      VARCHAR(4)   NOT NULL DEFAULT '',
  color         VARCHAR(12)  NOT NULL DEFAULT 'sage',
  avatar_file   VARCHAR(80)  NULL,
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  joined        DATE         NOT NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Universities and schools students can pick in the book, sign-up and
-- profile forms. The admin manages the list (admin.php → Universities).
-- When a seller types one that is not on it yet, the trigger
-- trg_books_ai_university (03-triggers-audit.sql) adds it with
-- reviewed = 0, so the admin can keep it, fix its spelling or merge it.
-- The name is UNIQUE and the collation ignores upper/lower case, so
-- "University of Tirana" and "university of tirana" can never both exist.
-- Books and users keep the name as text; renaming here updates them.
CREATE TABLE IF NOT EXISTS universities (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(150) NOT NULL,
  reviewed    TINYINT(1)   NOT NULL DEFAULT 0,
  added_by    VARCHAR(40)  NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_universities_name (name),
  CONSTRAINT fk_uni_user FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Book listings. Deleting a seller deletes their listings (CASCADE);
-- a subject cannot be deleted while books still use it (RESTRICT) — the
-- API first moves those books to 'other'.
CREATE TABLE IF NOT EXISTS books (
  id              VARCHAR(40)   NOT NULL PRIMARY KEY,
  seller_id       VARCHAR(40)   NOT NULL,
  title           VARCHAR(200)  NOT NULL,
  author          VARCHAR(150)  NOT NULL,
  isbn            VARCHAR(20)   NOT NULL,
  category_id     VARCHAR(60)   NOT NULL,
  description     TEXT          NOT NULL,
  price           DECIMAL(8,2)  NOT NULL,
  original_price  DECIMAL(8,2)  NOT NULL DEFAULT 0,
  book_condition  ENUM('New','Like New','Good','Acceptable') NOT NULL DEFAULT 'Good',
  status          ENUM('Available','Reserved','Sold') NOT NULL DEFAULT 'Available',
  university      VARCHAR(150)  NOT NULL DEFAULT '',
  faculty         VARCHAR(150)  NOT NULL DEFAULT '',
  program         VARCHAR(150)  NOT NULL DEFAULT '',
  course          VARCHAR(150)  NOT NULL DEFAULT 'General studies',
  level           VARCHAR(60)   NULL,
  listed_on       DATE          NOT NULL,
  cover           VARCHAR(30)   NOT NULL DEFAULT 'design',
  featured        TINYINT(1)    NOT NULL DEFAULT 0,
  created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_books_seller (seller_id),
  INDEX idx_books_category (category_id),
  INDEX idx_books_status (status),
  CONSTRAINT fk_books_seller   FOREIGN KEY (seller_id)   REFERENCES users(id)      ON DELETE CASCADE,
  CONSTRAINT fk_books_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Up to four photos per book. Only the random file NAME is stored here;
-- the file itself lives in backend/storage/uploads (Java 4).
CREATE TABLE IF NOT EXISTS book_images (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  book_id    VARCHAR(40)  NOT NULL,
  file_name  VARCHAR(80)  NOT NULL,
  position   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_images_book (book_id),
  CONSTRAINT fk_images_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The heart button. One row per (student, book).
CREATE TABLE IF NOT EXISTS favorites (
  user_id     VARCHAR(40) NOT NULL,
  book_id     VARCHAR(40) NOT NULL,
  created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, book_id),
  CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_fav_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Recently viewed" on the buyer dashboard.
CREATE TABLE IF NOT EXISTS book_views (
  user_id    VARCHAR(40) NOT NULL,
  book_id    VARCHAR(40) NOT NULL,
  viewed_at  DATETIME(3) NOT NULL,
  PRIMARY KEY (user_id, book_id),
  CONSTRAINT fk_view_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_view_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The chat was removed from Echoo. Older installs still have its table,
-- so it is dropped here (buying now happens through checkout + orders).
DROP TABLE IF EXISTS messages;

-- Orders from the checkout page (the payment is a DEMO — no money moves).
-- * Title and price are COPIED from the book, so the receipt stays correct
--   even if the seller edits or deletes the listing later.
-- * Only the card brand and the LAST 4 digits are kept. The full number and
--   the CVC are never stored anywhere (not in MySQL, not in a log).
-- * The buyer's contact details (name, email, phone, address) are stored
--   ENCRYPTED with AES-256-GCM (Java 7, backend/lib/crypto.php) and are
--   decrypted only for the buyer and the seller of that order.
-- * trg_orders_ai / trg_orders_au (03-triggers-audit.sql) update the book's
--   status automatically when an order is placed, completed or cancelled.
CREATE TABLE IF NOT EXISTS orders (
  id                 VARCHAR(40)   NOT NULL PRIMARY KEY,
  reference          CHAR(12)      NOT NULL,
  book_id            VARCHAR(40)   NULL,
  buyer_id           VARCHAR(40)   NULL,
  seller_id          VARCHAR(40)   NULL,
  book_title         VARCHAR(200)  NOT NULL,
  book_price         DECIMAL(8,2)  NOT NULL,
  shipping_fee       DECIMAL(8,2)  NOT NULL DEFAULT 0,
  total              DECIMAL(8,2)  NOT NULL,
  payment_method     ENUM('card','cash') NOT NULL,
  card_brand         VARCHAR(20)   NULL,
  card_last4         CHAR(4)       NULL,
  fulfillment        ENUM('pickup','delivery') NOT NULL,
  pickup_point       VARCHAR(40)   NULL,
  contact_encrypted  TEXT          NOT NULL,
  status             ENUM('Paid','Pending','Completed','Cancelled') NOT NULL,
  created_at         DATETIME(3)   NOT NULL,
  updated_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_orders_reference (reference),
  INDEX idx_orders_buyer (buyer_id),
  INDEX idx_orders_seller (seller_id),
  INDEX idx_orders_book (book_id),
  CONSTRAINT fk_ord_book   FOREIGN KEY (book_id)   REFERENCES books(id) ON DELETE SET NULL,
  CONSTRAINT fk_ord_buyer  FOREIGN KEY (buyer_id)  REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_ord_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Report this listing" — reviewed by the admin.
CREATE TABLE IF NOT EXISTS reports (
  id           VARCHAR(40)  NOT NULL PRIMARY KEY,
  book_id      VARCHAR(40)  NOT NULL,
  reporter_id  VARCHAR(40)  NULL,
  reason       VARCHAR(500) NOT NULL,
  created_on   DATE         NOT NULL,
  resolved     TINYINT(1)   NOT NULL DEFAULT 0,
  CONSTRAINT fk_rep_book FOREIGN KEY (book_id)     REFERENCES books(id) ON DELETE CASCADE,
  CONSTRAINT fk_rep_user FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Remember me" cookie (Java 7 cookies + Java 8 sessions).
-- The cookie holds selector:validator; we store only a SHA-256 hash of the
-- validator, so a stolen database copy cannot be used to log in.
CREATE TABLE IF NOT EXISTS remember_tokens (
  selector        CHAR(24)    NOT NULL PRIMARY KEY,
  user_id         VARCHAR(40) NOT NULL,
  validator_hash  CHAR(64)    NOT NULL,
  expires_at      DATETIME    NOT NULL,
  CONSTRAINT fk_tok_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
