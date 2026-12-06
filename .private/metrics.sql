CREATE TABLE IF NOT EXISTS iejn_metrics_daily (
 day DATE NOT NULL,
 post_id VARCHAR(64) NOT NULL DEFAULT '',
 views INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (day,post_id),
 KEY iejn_metrics_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_metrics_visitors (
 day DATE NOT NULL,
 visitor CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY (day,visitor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS iejn_metrics_presence (
 visitor CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 post_id VARCHAR(64) NOT NULL DEFAULT '',
 last_seen DATETIME NOT NULL,
 KEY iejn_metrics_presence_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
