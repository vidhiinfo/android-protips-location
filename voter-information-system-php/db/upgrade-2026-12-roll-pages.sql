-- =====================================================================
-- Roll pages a panna pramukh looks after (workers.pages, e.g. "3-5, 8"); a page = 30 serial numbers of the booth.
-- The application also adds this automatically on the first page load after the update. Safe to run more than once.
-- =====================================================================
SET @have := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'workers' AND column_name = 'pages');
SET @sql := IF(@have = 0, 'ALTER TABLE workers ADD COLUMN pages VARCHAR(200) NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
