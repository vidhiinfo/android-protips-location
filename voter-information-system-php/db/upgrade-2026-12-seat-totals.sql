-- Official seat (ward / assembly) totals from the return of election (e.g. MCD 2022, SEC Delhi Form 18).
-- Used by Results when a seat has no booth-wise rows. seat_booth_results: the official booth-wise break-up (Form 17).
CREATE TABLE IF NOT EXISTS seat_totals (
    id            BIGINT      NOT NULL AUTO_INCREMENT PRIMARY KEY,
    election_id   BIGINT      NOT NULL,
    assembly_no   INT         NOT NULL COMMENT 'ward no in MCD mode',
    candidate_id  BIGINT      NOT NULL,
    votes         INT         NOT NULL,
    CONSTRAINT uk_seat_total UNIQUE (election_id, candidate_id),
    INDEX idx_seat_total (election_id, assembly_no),
    CONSTRAINT fk_seat_total_candidate FOREIGN KEY (candidate_id) REFERENCES candidates (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seat_polls (
    id              BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
    election_id     BIGINT       NOT NULL,
    assembly_no     INT          NOT NULL,
    valid_votes     INT,
    rejected_votes  INT,
    tendered_votes  INT,
    source          VARCHAR(255),
    note            VARCHAR(255),
    CONSTRAINT uk_seat_poll UNIQUE (election_id, assembly_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seat_booth_results (
    id            BIGINT       NOT NULL AUTO_INCREMENT PRIMARY KEY,
    election_id   BIGINT       NOT NULL,
    assembly_no   INT          NOT NULL,
    seq           INT          NOT NULL COMMENT 'order on the result sheet',
    booth_label   VARCHAR(20)  NOT NULL COMMENT 'polling station no as printed, e.g. 54A',
    kind          VARCHAR(10)  NOT NULL DEFAULT 'booth' COMMENT 'booth, postal or combined',
    note          VARCHAR(255),
    candidate_id  BIGINT       NOT NULL,
    votes         INT          NOT NULL,
    CONSTRAINT uk_seat_booth UNIQUE (candidate_id, seq),
    INDEX idx_seat_booth (election_id, assembly_no),
    CONSTRAINT fk_seat_booth_candidate FOREIGN KEY (candidate_id) REFERENCES candidates (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
