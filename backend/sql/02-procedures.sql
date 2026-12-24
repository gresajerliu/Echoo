-- =====================================================================
-- ECHOO · 02-procedures.sql  — stored procedures
-- ---------------------------------------------------------------------
-- WHAT:  Seven stored procedures the PHP code calls with CALL ... .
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
--        * sp_user_orders          → backend/lib/repository.php (the
--                                    "My orders" page: purchases + sales)
--        * sp_seller_revenue       → backend/lib/repository.php (seller
--                                    dashboard: OUT parameters)
--        * sp_university_list      → admin.php → Universities (each
--                                    university with its books and students)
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
  (SELECT COUNT(*) FROM reports WHERE resolved = 0)          AS reports_open,
  (SELECT COUNT(*) FROM orders WHERE status <> 'Cancelled')  AS orders_total,
  (SELECT COALESCE(SUM(total), 0) FROM orders
     WHERE status IN ('Paid', 'Completed'))                  AS revenue_total;

DROP PROCEDURE IF EXISTS sp_count_user_listings;
CREATE PROCEDURE sp_count_user_listings(IN p_user_id VARCHAR(40), OUT p_total INT)
SELECT COUNT(*) INTO p_total FROM books WHERE seller_id = p_user_id;

DROP PROCEDURE IF EXISTS sp_user_orders;
CREATE PROCEDURE sp_user_orders(IN p_user_id VARCHAR(40))
SELECT o.*,
       IF(o.buyer_id = p_user_id, 'buyer', 'seller') AS my_role
FROM orders o
WHERE o.buyer_id = p_user_id OR o.seller_id = p_user_id
ORDER BY o.created_at DESC;

DROP PROCEDURE IF EXISTS sp_seller_revenue;
CREATE PROCEDURE sp_seller_revenue(IN p_seller_id VARCHAR(40), OUT p_sales INT, OUT p_revenue DECIMAL(10,2))
SELECT COUNT(*), COALESCE(SUM(total - shipping_fee), 0) INTO p_sales, p_revenue
FROM orders
WHERE seller_id = p_seller_id AND status IN ('Paid', 'Completed');

-- New universities (typed by a seller, not checked yet) come first.
-- "=" ignores upper/lower case here (utf8mb4_unicode_ci), so a book saved
-- as "university of tirana" is counted under "University of Tirana".
DROP PROCEDURE IF EXISTS sp_university_list;
CREATE PROCEDURE sp_university_list()
SELECT un.id, un.name, un.reviewed, un.created_at, u.name AS added_by_name,
       (SELECT COUNT(*) FROM books b WHERE b.university = un.name) AS books,
       (SELECT COUNT(*) FROM users s WHERE s.university = un.name) AS students
FROM universities un
LEFT JOIN users u ON u.id = un.added_by
ORDER BY un.reviewed ASC, un.name;
