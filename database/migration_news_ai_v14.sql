-- Migration v14: Hệ thống AI tự động thu thập & cập nhật Tin tức hoa Bloomora
-- Tận dụng bảng news_posts & news_categories hiện có, không tạo bảng bài viết trùng lặp.
SET NAMES utf8mb4;

ALTER TABLE news_posts
    MODIFY COLUMN status ENUM('draft', 'pending_review', 'published', 'hidden', 'rejected', 'deleted') NOT NULL DEFAULT 'published';

ALTER TABLE news_posts
    ADD COLUMN IF NOT EXISTS is_ai_generated TINYINT(1) NOT NULL DEFAULT 0 AFTER author_id,
    ADD COLUMN IF NOT EXISTS source_id INT NULL AFTER is_ai_generated,
    ADD COLUMN IF NOT EXISTS source_url VARCHAR(500) NULL AFTER source_id,
    ADD COLUMN IF NOT EXISTS source_name VARCHAR(150) NULL AFTER source_url,
    ADD COLUMN IF NOT EXISTS source_published_at DATETIME NULL AFTER source_name,
    ADD COLUMN IF NOT EXISTS fetched_at DATETIME NULL AFTER source_published_at,
    ADD COLUMN IF NOT EXISTS seo_keywords VARCHAR(500) NULL AFTER fetched_at,
    ADD COLUMN IF NOT EXISTS thumbnail_alt VARCHAR(255) NULL AFTER seo_keywords,
    ADD COLUMN IF NOT EXISTS image_missing TINYINT(1) NOT NULL DEFAULT 0 AFTER thumbnail_alt,
    ADD COLUMN IF NOT EXISTS rejection_reason VARCHAR(255) NULL AFTER image_missing,
    ADD COLUMN IF NOT EXISTS content_hash CHAR(64) NULL AFTER rejection_reason;

CREATE TABLE IF NOT EXISTS news_sources (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    source_type ENUM('rss', 'api', 'website') NOT NULL DEFAULT 'rss',
    url VARCHAR(500) NOT NULL,
    category_id INT NULL,
    topic VARCHAR(150) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_fetched_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_news_sources_cat FOREIGN KEY (category_id) REFERENCES news_categories(id) ON DELETE SET NULL,
    KEY idx_sources_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS news_ai_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS news_ai_jobs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trigger_type ENUM('cron', 'manual') NOT NULL DEFAULT 'cron',
    status ENUM('running', 'completed', 'failed') NOT NULL DEFAULT 'running',
    sources_checked INT NOT NULL DEFAULT 0,
    items_fetched INT NOT NULL DEFAULT 0,
    posts_created INT NOT NULL DEFAULT 0,
    duplicates_skipped INT NOT NULL DEFAULT 0,
    error_message TEXT NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    KEY idx_ai_jobs_status (status, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS news_ai_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    job_id INT NULL,
    source_id INT NULL,
    level ENUM('info', 'warning', 'error') NOT NULL DEFAULT 'info',
    message VARCHAR(500) NOT NULL,
    context_json TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_logs_job FOREIGN KEY (job_id) REFERENCES news_ai_jobs(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_logs_source FOREIGN KEY (source_id) REFERENCES news_sources(id) ON DELETE SET NULL,
    KEY idx_ai_logs_job (job_id, level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO news_ai_settings (setting_key, setting_value) VALUES
('auto_enabled', '0'),
('posts_per_run', '3'),
('frequency_minutes', '360'),
('daily_limit', '10'),
('ai_provider', 'gemini'),
('ai_model', 'gemini-2.0-flash'),
('default_status', 'pending_review'),
('selected_topics', '["Top 10 loài hoa đẹp theo mùa","Ý nghĩa các loài hoa","Xu hướng hoa tươi","Cách chọn hoa theo dịp","Hướng dẫn chăm sóc hoa","Nghệ thuật cắm hoa","Kiến thức về hoa và cây cảnh","Gợi ý quà tặng bằng hoa"]'),
('last_run_at', ''),
('last_error', '');

INSERT IGNORE INTO news_sources (id, name, source_type, url, category_id, topic, is_active) VALUES
(1, 'VnExpress Đời Sống RSS', 'rss', 'https://vnexpress.net/rss/doi-song.rss', 3, 'Hướng dẫn chăm sóc hoa', 1),
(2, 'VnExpress Gia Đình & Đời Sống RSS', 'rss', 'https://vnexpress.net/rss/gia-dinh.rss', 3, 'Hướng dẫn chăm sóc hoa', 1);
