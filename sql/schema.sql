-- Django Desk — schema v1
-- Run once on cPanel MySQL: mysql -u user -p db < schema.sql

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------
-- profile: a single-row config table. Seeded from onahjonah.xyz.
-- ----------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS profile (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name       VARCHAR(120) NOT NULL,
    headline        VARCHAR(255) NOT NULL,
    skills          JSON NOT NULL COMMENT 'array of skill keywords with weights',
    domains         JSON NOT NULL COMMENT 'sector tags: agritech, edtech, civic, fintech, health',
    seniority       VARCHAR(40) NOT NULL DEFAULT 'senior',
    years_exp       TINYINT UNSIGNED NOT NULL DEFAULT 8,
    location_pref   VARCHAR(120) NOT NULL DEFAULT 'remote-emea',
    timezone        VARCHAR(60)  NOT NULL DEFAULT 'Africa/Lagos',
    salary_floor    INT UNSIGNED NOT NULL DEFAULT 40000 COMMENT 'USD/yr',
    blocked_terms   JSON NOT NULL COMMENT 'auto-reject if title/desc contains these',
    blocked_companies JSON NOT NULL,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- sources: feed registry. Each row = one fetcher target.
-- ----------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sources (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(40) NOT NULL UNIQUE COMMENT 'wwr_backend, python_org, remotive...',
    name            VARCHAR(120) NOT NULL,
    fetcher_class   VARCHAR(120) NOT NULL COMMENT 'PHP class under DjangoDesk\\Fetchers',
    endpoint        VARCHAR(500) NOT NULL,
    enabled         TINYINT(1) NOT NULL DEFAULT 1,
    last_fetched_at TIMESTAMP NULL,
    last_status     VARCHAR(40) NULL,
    last_error      TEXT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- jobs: canonical store. external_id+source_id is unique to dedupe re-fetches.
-- ----------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS jobs (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_id       INT UNSIGNED NOT NULL,
    external_id     VARCHAR(255) NOT NULL COMMENT 'feed-provided id, or hashed URL',
    url             VARCHAR(1000) NOT NULL,
    title           VARCHAR(500) NOT NULL,
    company         VARCHAR(255) NOT NULL DEFAULT '',
    location        VARCHAR(255) NOT NULL DEFAULT '',
    salary_text     VARCHAR(255) NOT NULL DEFAULT '',
    description     MEDIUMTEXT NULL,
    description_hash CHAR(40) NOT NULL DEFAULT '' COMMENT 'sha1 of normalized desc',
    tags            JSON NULL,
    posted_at       DATETIME NULL,
    fetched_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    score           DECIMAL(4,2) NOT NULL DEFAULT 0.00,
    score_components JSON NULL COMMENT 'breakdown for debugging',
    status          ENUM('new','saved','applied','interview','rejected','closed','hidden')
                    NOT NULL DEFAULT 'new',
    notes           TEXT NULL,
    notified_at     TIMESTAMP NULL COMMENT 'when this was first emailed',
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_source_external (source_id, external_id),
    KEY idx_status_score (status, score DESC),
    KEY idx_posted (posted_at DESC),
    KEY idx_fetched (fetched_at DESC),
    CONSTRAINT fk_jobs_source FOREIGN KEY (source_id) REFERENCES sources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- runs: audit trail. One row per cron invocation.
-- ----------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS runs (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind            ENUM('fetch','score','digest') NOT NULL,
    started_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at     TIMESTAMP NULL,
    jobs_seen       INT UNSIGNED NOT NULL DEFAULT 0,
    jobs_new        INT UNSIGNED NOT NULL DEFAULT 0,
    jobs_notified   INT UNSIGNED NOT NULL DEFAULT 0,
    error           TEXT NULL,
    KEY idx_kind_started (kind, started_at DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- email_log: which jobs went out in which digest. Prevents duplicates.
-- ----------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS email_log (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id          BIGINT UNSIGNED NOT NULL,
    sent_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    recipient       VARCHAR(255) NOT NULL,
    subject         VARCHAR(500) NOT NULL,
    job_ids         JSON NOT NULL COMMENT 'array of job.id included',
    smtp_response   TEXT NULL,
    KEY idx_sent (sent_at DESC),
    CONSTRAINT fk_email_run FOREIGN KEY (run_id) REFERENCES runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
