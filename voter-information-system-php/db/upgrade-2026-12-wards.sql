-- =====================================================================
-- Ward names (Masters > Wards) and mandals that follow wards (Admin > Settings).
-- The application also adds this automatically on the first page load after the update. Safe to run more than once.
-- =====================================================================
CREATE TABLE IF NOT EXISTS wards (
    id          BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ward_no     INT          NOT NULL,
    name        VARCHAR(100) NOT NULL,
    name_local  VARCHAR(100),
    active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME,
    UNIQUE KEY uk_ward_no (ward_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET @have := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mandals' AND column_name = 'ward_no');
SET @sql := IF(@have = 0, 'ALTER TABLE mandals ADD COLUMN ward_no INT NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
