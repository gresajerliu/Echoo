-- =====================================================================
-- ECHOO · 02-procedures.sql  — stored procedures
-- ---------------------------------------------------------------------
-- WHAT:  Four stored procedures the PHP code calls with CALL ... .
-- WHY:   Keeps a few frequently used queries inside MySQL, with fixed
--        parameters, exactly like sp_lista_studentet / sp_gjej_studentin
--        in Java 5. Parameters are passed by PDO, never glued into SQL.
-- COURSE: Java 5 (stored procedures, IN and OUT parameters).
-- CONNECTS TO:
--        * sp_find_user_by_email   → backend/lib/auth.php (login)
--        * sp_category_counts      → backend/lib/repository.php (the book
--                                    counts on the Categories page)
--        * sp_marketplace_stats    → backend/lib/repository.php (admin)
--        * sp_count_user_listings  → api route "admin.user.delete" message
-- NOTE:  Each procedure is ONE SQL statement, so no BEGIN/END and no
--        DELIMITER change are needed (same rule as the course files).
-- =====================================================================
USE echoo;

DROP PROCEDURE IF EXISTS sp_find_user_by_email;
CREATE PROCEDURE sp_find_user_by_email(IN p_email VARCHAR(150))
SELECT id, name, email, password_hash, role, active
FROM users
WHERE email = LOWER(TRIM(p_email))
LIMIT 1;

DROP PROCEDURE IF EXISTS sp_category_counts;
CREATE PROCEDURE sp_category_counts()
SELECT c.id, COUNT(b.id) AS total
FROM categories c
LEFT JOIN books b ON b.category_id = c.id AND b.status <> 'Sold'
GROUP BY c.id;

DROP PROCEDURE IF EXISTS sp_marketplace_stats;
CREATE PROCEDURE sp_marketplace_stats()
SELECT
  (SELECT COUNT(*) FROM users WHERE active = 1)              AS users_total,
  (SELECT COUNT(*) FROM books)                               AS books_total,
  (SELECT COUNT(*) FROM books WHERE status = 'Available')    AS books_available,
  (SELECT COUNT(*) FROM books WHERE status = 'Sold')         AS books_sold,
  (SELECT COUNT(*) FROM reports WHERE resolved = 0)          AS reports_open;

DROP PROCEDURE IF EXISTS sp_count_user_listings;
CREATE PROCEDURE sp_count_user_listings(IN p_user_id VARCHAR(40), OUT p_total INT)
SELECT COUNT(*) INTO p_total FROM books WHERE seller_id = p_user_id;
