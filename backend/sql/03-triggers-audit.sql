-- =====================================================================
-- ECHOO · 03-triggers-audit.sql  — audit history + triggers
-- ---------------------------------------------------------------------
-- WHAT:  An audit table that records every change to a book listing, and
--        triggers that fill it automatically. Two more triggers clean up
--        emails before they are stored.
-- WHY:   The admin can see who changed a price or status, and when — even
--        after a listing is deleted, because the AFTER DELETE trigger keeps
--        the old values. The PHP code does not have to remember to log:
--        MySQL does it on every INSERT / UPDATE / DELETE.
-- COURSE: Java 6 (BEFORE/AFTER triggers, OLD and NEW, audit_studentet).
-- CONNECTS TO:
--        * audit_books is read by backend/lib/repository.php →
--          echoo_audit_history(), exposed as api/index.php?action=admin.audit
--          (admin only).
--        * trg_users_bi / trg_users_bu work together with
--          sp_find_user_by_email in 02-procedures.sql (both lowercase).
-- NOTE:  One SQL statement per trigger → no DELIMITER needed.
--        Re-running this file never deletes the audit history.
-- =====================================================================
USE echoo;

CREATE TABLE IF NOT EXISTS audit_books (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  book_id         VARCHAR(40)  NOT NULL,
  action          ENUM('INSERT','UPDATE','DELETE') NOT NULL,
  title_before    VARCHAR(200) NULL,
  title_after     VARCHAR(200) NULL,
  price_before    DECIMAL(8,2) NULL,
  price_after     DECIMAL(8,2) NULL,
  status_before   VARCHAR(20)  NULL,
  status_after    VARCHAR(20)  NULL,
  seller_id       VARCHAR(40)  NULL,
  changed_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_book (book_id),
  INDEX idx_audit_time (changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- BEFORE INSERT / UPDATE on users: normalise the email (trim + lowercase)
-- so "Arta@Student.Echoo " and "arta@student.echoo" are the same account.
DROP TRIGGER IF EXISTS trg_users_bi;
CREATE TRIGGER trg_users_bi
BEFORE INSERT ON users
FOR EACH ROW
SET NEW.email = LOWER(TRIM(NEW.email));

DROP TRIGGER IF EXISTS trg_users_bu;
CREATE TRIGGER trg_users_bu
BEFORE UPDATE ON users
FOR EACH ROW
SET NEW.email = LOWER(TRIM(NEW.email));

-- AFTER INSERT on books: a new listing was created.
DROP TRIGGER IF EXISTS trg_books_ai;
CREATE TRIGGER trg_books_ai
AFTER INSERT ON books
FOR EACH ROW
INSERT INTO audit_books
  (book_id, action, title_before, title_after, price_before, price_after,
   status_before, status_after, seller_id)
VALUES
  (NEW.id, 'INSERT', NULL, NEW.title, NULL, NEW.price,
   NULL, NEW.status, NEW.seller_id);

-- AFTER UPDATE on books: keep both the OLD and the NEW values.
DROP TRIGGER IF EXISTS trg_books_au;
CREATE TRIGGER trg_books_au
AFTER UPDATE ON books
FOR EACH ROW
INSERT INTO audit_books
  (book_id, action, title_before, title_after, price_before, price_after,
   status_before, status_after, seller_id)
VALUES
  (NEW.id, 'UPDATE', OLD.title, NEW.title, OLD.price, NEW.price,
   OLD.status, NEW.status, NEW.seller_id);

-- AFTER DELETE on books: the row is gone, but its last state is kept here.
DROP TRIGGER IF EXISTS trg_books_ad;
CREATE TRIGGER trg_books_ad
AFTER DELETE ON books
FOR EACH ROW
INSERT INTO audit_books
  (book_id, action, title_before, title_after, price_before, price_after,
   status_before, status_after, seller_id)
VALUES
  (OLD.id, 'DELETE', OLD.title, NULL, OLD.price, NULL,
   OLD.status, NULL, OLD.seller_id);
