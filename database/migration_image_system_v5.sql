-- ============================================================================
-- NÂNG CẤP HỆ THỐNG THƯ VIỆN & QUẢN LÝ HÌNH ẢNH BLOOMORA — MIGRATION v5
-- Mở rộng bảng `product_images` và `products` một cách an toàn (Idempotent)
-- Không xóa dữ liệu sản phẩm hay ảnh hiện có.
-- ============================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS bloomora_add_col_if_missing $$
CREATE PROCEDURE bloomora_add_col_if_missing(
    IN p_table VARCHAR(64),
    IN p_col VARCHAR(64),
    IN p_def TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND COLUMN_NAME = p_col
    ) THEN
        SET @ddl = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_col, '` ', p_def);
        PREPARE stmt FROM @ddl;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END $$

DROP PROCEDURE IF EXISTS bloomora_add_idx_if_missing $$
CREATE PROCEDURE bloomora_add_idx_if_missing(
    IN p_table VARCHAR(64),
    IN p_idx VARCHAR(64),
    IN p_def TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND INDEX_NAME = p_idx
    ) THEN
        SET @ddl = CONCAT('ALTER TABLE `', p_table, '` ADD INDEX `', p_idx, '` ', p_def);
        PREPARE stmt FROM @ddl;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END $$

-- 1. Mở rộng `product_images` với metadata nguồn, giấy phép, loại ảnh, kích thước và hash trùng lặp
CALL bloomora_add_col_if_missing('product_images', 'image_type', "ENUM('main','detail') NOT NULL DEFAULT 'detail' AFTER `alt_text`") $$
CALL bloomora_add_col_if_missing('product_images', 'thumbnail_path', "VARCHAR(500) NULL DEFAULT NULL AFTER `image_path`") $$
CALL bloomora_add_col_if_missing('product_images', 'source_url', "VARCHAR(500) NULL DEFAULT NULL AFTER `sort_order`") $$
CALL bloomora_add_col_if_missing('product_images', 'source_platform', "VARCHAR(50) NULL DEFAULT NULL AFTER `source_url`") $$
CALL bloomora_add_col_if_missing('product_images', 'author', "VARCHAR(150) NULL DEFAULT NULL AFTER `source_platform`") $$
CALL bloomora_add_col_if_missing('product_images', 'license_info', "VARCHAR(255) NULL DEFAULT NULL AFTER `author`") $$
CALL bloomora_add_col_if_missing('product_images', 'license_verified', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `license_info`") $$
CALL bloomora_add_col_if_missing('product_images', 'width', "INT UNSIGNED NULL DEFAULT NULL AFTER `license_verified`") $$
CALL bloomora_add_col_if_missing('product_images', 'height', "INT UNSIGNED NULL DEFAULT NULL AFTER `width`") $$
CALL bloomora_add_col_if_missing('product_images', 'file_size', "INT UNSIGNED NULL DEFAULT NULL AFTER `height`") $$
CALL bloomora_add_col_if_missing('product_images', 'mime_type', "VARCHAR(60) NULL DEFAULT NULL AFTER `file_size`") $$
CALL bloomora_add_col_if_missing('product_images', 'file_hash', "CHAR(64) NULL DEFAULT NULL AFTER `mime_type`") $$

CALL bloomora_add_idx_if_missing('product_images', 'idx_pi_file_hash', '(`file_hash`)') $$
CALL bloomora_add_idx_if_missing('product_images', 'idx_pi_type_primary', '(`product_id`, `image_type`, `is_primary`)') $$

-- 2. Mở rộng `products` lưu đường dẫn thumbnail nén nhẹ dùng cho danh sách sản phẩm
CALL bloomora_add_col_if_missing('products', 'thumbnail_small', "VARCHAR(500) NULL DEFAULT NULL AFTER `thumbnail`") $$

DROP PROCEDURE IF EXISTS bloomora_add_col_if_missing $$
DROP PROCEDURE IF EXISTS bloomora_add_idx_if_missing $$

DELIMITER ;
