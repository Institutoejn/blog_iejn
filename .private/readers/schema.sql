CREATE TABLE IF NOT EXISTS iejn_r_settings (
 setting_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_subscribers (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 channel VARCHAR(16) CHARACTER SET ascii NOT NULL,
 contact VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(20) NOT NULL DEFAULT 'pending',
 frequency VARCHAR(16) NOT NULL,
 source VARCHAR(200) NOT NULL,
 consent_version VARCHAR(40) NOT NULL,
 consent_at DATETIME NOT NULL,
 confirmed_at DATETIME NULL,
 ended_at DATETIME NULL,
 end_reason VARCHAR(100) NULL,
 generation INT UNSIGNED NOT NULL DEFAULT 1,
 last_challenge_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 UNIQUE KEY iejn_r_contact (channel,contact),
 KEY iejn_r_eligible (channel,state,frequency,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_tokens (
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 subscriber_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 purpose VARCHAR(16) NOT NULL,
 generation INT UNSIGNED NOT NULL,
 expires_at DATETIME NOT NULL,
 consumed_at DATETIME NULL,
 KEY iejn_r_tokens_expiry (expires_at),
 FOREIGN KEY (subscriber_id) REFERENCES iejn_r_subscribers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 actor VARCHAR(50) NOT NULL,
 event VARCHAR(60) NOT NULL,
 subject VARCHAR(100) NOT NULL,
 detail TEXT NOT NULL,
 created_at DATETIME NOT NULL,
 KEY iejn_r_audit_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_limits (
 bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 attempts INT UNSIGNED NOT NULL,
 expires_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_seen (
 post_id VARCHAR(64) PRIMARY KEY,
 seen_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_campaigns (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 campaign_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 operation_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 kind VARCHAR(20) NOT NULL,
 channel VARCHAR(16) NOT NULL,
 state VARCHAR(20) NOT NULL DEFAULT 'approved',
 snapshot MEDIUMTEXT NOT NULL,
 reason VARCHAR(300) NOT NULL DEFAULT '',
 edition INT UNSIGNED NOT NULL DEFAULT 0,
 approved_by VARCHAR(50) NOT NULL,
 approved_at DATETIME NOT NULL,
 scheduled_at DATETIME NOT NULL,
 recipient_cutoff DATETIME NOT NULL,
 cursor_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
 expanded TINYINT NOT NULL DEFAULT 0,
 parent_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 created_at DATETIME NOT NULL,
 KEY iejn_r_campaign_due (state,scheduled_at),
 KEY iejn_r_campaign_parent (parent_id)
 ,KEY iejn_r_campaign_operation (operation_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_queue (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 job_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 subscriber_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 campaign_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 kind VARCHAR(20) NOT NULL,
 channel VARCHAR(16) NOT NULL,
 state VARCHAR(20) NOT NULL DEFAULT 'pending',
 generation INT UNSIGNED NOT NULL,
 payload MEDIUMTEXT NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 available_at DATETIME NOT NULL,
 started_at DATETIME NULL,
 provider_id VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NULL,
 failure_code VARCHAR(80) NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 KEY iejn_r_jobs_due (state,available_at,id),
 KEY iejn_r_jobs_contact (subscriber_id,state),
 KEY iejn_r_provider_message (channel,provider_id),
 FOREIGN KEY (subscriber_id) REFERENCES iejn_r_subscribers(id) ON DELETE CASCADE,
 FOREIGN KEY (campaign_id) REFERENCES iejn_r_campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_events (
 event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 queue_id BIGINT UNSIGNED NOT NULL,
 event_type VARCHAR(20) NOT NULL,
 created_at DATETIME NOT NULL,
 KEY iejn_r_events_job (queue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_receipts (
 item_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 queue_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL,
 KEY iejn_r_receipt_job (queue_id),
 FOREIGN KEY (queue_id) REFERENCES iejn_r_queue(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_r_provider_attempts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 provider_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 attempted_at DATETIME NOT NULL,
 KEY iejn_r_budget (provider_key,attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
