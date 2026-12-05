-- =====================================================
-- EquipRent - Database extras: VIEW, TRIGGERS, PROCEDURE
-- Import this AFTER schema.sql and seed.sql
-- (phpMyAdmin -> equiprent -> Import -> extras.sql -> Go)
-- =====================================================
USE equiprent;

-- -----------------------------------------------------
-- 1. VIEW: one row per equipment with its booking stats
--    A view is a "saved SELECT" - we read it like a table.
-- -----------------------------------------------------
DROP VIEW IF EXISTS v_equipment_stats;
CREATE VIEW v_equipment_stats AS
SELECT e.id                                   AS equipment_id,
       e.title,
       u.name                                 AS owner_name,
       COUNT(DISTINCT b.id)                   AS total_bookings,
       COUNT(DISTINCT CASE WHEN b.status = 'completed' THEN b.id END) AS completed_bookings,
       COUNT(DISTINCT r.id)                   AS review_count,
       ROUND(AVG(r.rating), 1)                AS avg_rating
FROM equipment e
JOIN users u          ON u.id = e.owner_id
LEFT JOIN bookings b  ON b.equipment_id = e.id
LEFT JOIN reviews r   ON r.booking_id = b.id
GROUP BY e.id, e.title, u.name;

DELIMITER $$

-- -----------------------------------------------------
-- 2. TRIGGER: every booking status change is logged
--    automatically - even if PHP forgets to log it.
-- -----------------------------------------------------
DROP TRIGGER IF EXISTS trg_booking_status_log$$
CREATE TRIGGER trg_booking_status_log
AFTER UPDATE ON bookings
FOR EACH ROW
BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value)
        VALUES (NULL, 'status_change', 'bookings', NEW.id, OLD.status, NEW.status);
    END IF;
END$$

-- -----------------------------------------------------
-- 3. TRIGGER: a review is allowed only for a COMPLETED booking
--    (business rule enforced inside the database itself)
-- -----------------------------------------------------
DROP TRIGGER IF EXISTS trg_review_only_completed$$
CREATE TRIGGER trg_review_only_completed
BEFORE INSERT ON reviews
FOR EACH ROW
BEGIN
    IF (SELECT status FROM bookings WHERE id = NEW.booking_id) <> 'completed' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Review allowed only for completed bookings';
    END IF;
END$$

-- -----------------------------------------------------
-- 4. PROCEDURE: pending requests whose start date has passed
--    become 'expired' (the owner never answered in time).
--    PHP calls it with:  CALL sp_expire_pending();
-- -----------------------------------------------------
DROP PROCEDURE IF EXISTS sp_expire_pending$$
CREATE PROCEDURE sp_expire_pending()
BEGIN
    UPDATE bookings
    SET status = 'expired'
    WHERE status = 'pending'
      AND start_date < CURDATE();
END$$

DELIMITER ;
