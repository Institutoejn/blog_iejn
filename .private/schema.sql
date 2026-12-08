CREATE TABLE IF NOT EXISTS iejn_users (
 id INT UNSIGNED NOT NULL PRIMARY KEY,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 auth_version CHAR(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_posts (
 id VARCHAR(64) NOT NULL PRIMARY KEY,
 slug VARCHAR(190) NOT NULL UNIQUE,
 title VARCHAR(180) NOT NULL,
 excerpt TEXT NOT NULL,
 content MEDIUMTEXT NOT NULL,
 image VARCHAR(255) NOT NULL,
 category VARCHAR(64) NOT NULL,
 published_at DATETIME(6) NOT NULL,
 submission_id VARCHAR(64) NOT NULL UNIQUE,
 status VARCHAR(16) NOT NULL DEFAULT 'publicado',
 notes TEXT NULL,
 updated_at DATETIME(6) NULL,
 INDEX iejn_published (published_at),
 INDEX iejn_status_date (status,published_at),
 INDEX iejn_category_date (category,published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_login_attempts (
 attempt_key CHAR(64) NOT NULL PRIMARY KEY,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 window_start BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
