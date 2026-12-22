-- StenoHire MySQL schema (MySQL 8.0.16+). The server also runs this automatically on start.
-- Manual setup:
--   CREATE DATABASE stenohire CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
--   CREATE USER 'steno'@'%' IDENTIFIED BY 'change-me';
--   GRANT ALL ON stenohire.* TO 'steno'@'%';
--   mysql -u steno -p stenohire < schema.sql

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role          ENUM('employer','steno','admin') NOT NULL,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL,
  phone         VARCHAR(20) NULL,
  password_hash VARCHAR(100) NOT NULL,
  organisation  VARCHAR(200) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS steno_profiles (
  user_id          INT UNSIGNED PRIMARY KEY,
  gender           ENUM('male','female','other') NOT NULL,
  state            VARCHAR(60) NOT NULL,
  district         VARCHAR(100) NOT NULL,
  city             VARCHAR(100) NULL,
  languages        JSON NOT NULL,
  qualifications   JSON NOT NULL,
  shorthand_wpm    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  typing_wpm       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  experience_years TINYINT UNSIGNED NOT NULL DEFAULT 0,
  availability     ENUM('full-time','part-time','freelance','contract') NOT NULL DEFAULT 'full-time',
  expected_salary  INT UNSIGNED NULL COMMENT 'INR per month',
  about            TEXT NULL,
  is_available     TINYINT(1) NOT NULL DEFAULT 1,
  verified         TINYINT(1) NOT NULL DEFAULT 0,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_steno_location (state, district),
  KEY idx_steno_gender (gender),
  CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hire_requests (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employer_id    INT UNSIGNED NOT NULL,
  steno_id       INT UNSIGNED NOT NULL,
  job_title      VARCHAR(150) NOT NULL,
  job_type       ENUM('full-time','part-time','freelance','contract') NOT NULL,
  location       VARCHAR(150) NULL,
  offered_salary INT UNSIGNED NULL,
  start_date     DATE NULL,
  message        TEXT NULL,
  status         ENUM('pending','accepted','declined','cancelled','hired') NOT NULL DEFAULT 'pending',
  steno_reply    TEXT NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_req_employer (employer_id),
  KEY idx_req_steno (steno_id),
  CONSTRAINT fk_req_employer FOREIGN KEY (employer_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_req_steno FOREIGN KEY (steno_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reviews (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id  INT UNSIGNED NOT NULL,
  employer_id INT UNSIGNED NOT NULL,
  steno_id    INT UNSIGNED NOT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  comment     TEXT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_review_request (request_id),
  KEY idx_review_steno (steno_id),
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT fk_rev_request FOREIGN KEY (request_id) REFERENCES hire_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_employer FOREIGN KEY (employer_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rev_steno FOREIGN KEY (steno_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
