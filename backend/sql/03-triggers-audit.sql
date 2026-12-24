-- =====================================================================
-- ECHOO · 03-triggers-audit.sql  — audit history + triggers
-- ---------------------------------------------------------------------
-- WHAT:  An audit table that records every change to a book listing, and
--        triggers that fill it automatically. Two more triggers clean up
--        emails before they are stored, and two triggers on orders keep
--        the book's status in step with the checkout (automatic change
--        history: placing an order marks the book Sold/Reserved, which in
--        turn fires trg_books_au and lands in audit_books). Two more put a
--        university a seller typed on the admin's list for review.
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
--        * trg_orders_ai / trg_orders_au react to order.create and
--          order.status in backend/lib/actions.php.
--        * trg_books_ai_university / trg_books_au_university fill the
--          universities table that admin.php → Universities manages.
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

-- AFTER INSERT on orders: a card payment sells the book at once; a "pay in
-- cash at pickup" order reserves it until the seller confirms the handover.
-- (This UPDATE fires trg_books_au, so the audit history shows the change.)
DROP TRIGGER IF EXISTS trg_orders_ai;
CREATE TRIGGER trg_orders_ai
AFTER INSERT ON orders
FOR EACH ROW
UPDATE books
SET status = IF(NEW.status = 'Paid', 'Sold', 'Reserved')
WHERE id = NEW.book_id;

-- AFTER UPDATE on orders: completed → the book is sold; cancelled → it goes
-- back on the shelf. Nothing happens when the status did not change.
DROP TRIGGER IF EXISTS trg_orders_au;
CREATE TRIGGER trg_orders_au
AFTER UPDATE ON orders
FOR EACH ROW
UPDATE books
SET status = CASE NEW.status WHEN 'Completed' THEN 'Sold' WHEN 'Cancelled' THEN 'Available' ELSE status END
WHERE id = NEW.book_id AND NEW.status <> OLD.status;

-- AFTER INSERT on books (a second trigger on the same event): a university
-- that is not on the list yet is added as "new" (reviewed = 0) with the
-- seller who typed it, for the admin to check. INSERT IGNORE skips names
-- that are already there (UNIQUE key, upper/lower case ignored).
DROP TRIGGER IF EXISTS trg_books_ai_university;
CREATE TRIGGER trg_books_ai_university
AFTER INSERT ON books
FOR EACH ROW
INSERT IGNORE INTO universities (name, reviewed, added_by)
SELECT NEW.university, 0, NEW.seller_id FROM DUAL
WHERE NEW.university <> '';

-- AFTER UPDATE on books: the same when a seller edits the university.
-- Status changes (orders, "mark as sold") leave the university alone and
-- add nothing.
DROP TRIGGER IF EXISTS trg_books_au_university;
CREATE TRIGGER trg_books_au_university
AFTER UPDATE ON books
FOR EACH ROW
INSERT IGNORE INTO universities (name, reviewed, added_by)
SELECT NEW.university, 0, NEW.seller_id FROM DUAL
WHERE NEW.university <> '' AND NEW.university <> OLD.university;

-- Installs from before the list existed: every university the books
-- already use goes on it, as checked (reviewed = 1). Names already on the
-- list are skipped, so running this file again changes nothing.
INSERT IGNORE INTO universities (name, reviewed)
SELECT DISTINCT TRIM(university), 1 FROM books WHERE TRIM(university) <> '';
