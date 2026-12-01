-- =====================================================================
-- Files kept in the database (Admin > Settings uploads, e.g. the letterhead for birthday letters).
-- The application also adds this automatically on the first page load after the update. Safe to run more than once.
-- =====================================================================
CREATE TABLE IF NOT EXISTS app_files (
    name        VARCHAR(64)   NOT NULL PRIMARY KEY,
    file_name   VARCHAR(200),
    mime        VARCHAR(100)  NOT NULL,
    size        INT           NOT NULL DEFAULT 0,
    sha1        CHAR(40)      NOT NULL,
    data        LONGTEXT      NOT NULL COMMENT 'base64',
    updated_by  VARCHAR(50),
    updated_at  DATETIME
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
