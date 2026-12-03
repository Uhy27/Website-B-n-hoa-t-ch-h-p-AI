-- ============================================================================
-- NÂNG CẤP HỆ THỐNG SẢN PHẨM BLOOMORA — MIGRATION v4
-- Hệ thống Loại sản phẩm động, Thuộc tính, Biến thể, Hình ảnh, Combo & Snapshot Đơn hàng
-- CSDL mục tiêu: bloomora_db | Bảng mã: utf8mb4_unicode_ci | Engine: InnoDB
-- An toàn & Idempotent: Giữ nguyên toàn bộ 80 sản phẩm, ID, đơn hàng & dữ liệu cũ
-- ============================================================================

USE `bloomora_db`;

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. BẢNG `product_types` (Loại sản phẩm)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_types` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `name`        VARCHAR(120) NOT NULL,
    `code`        VARCHAR(60)  NOT NULL,
    `slug`        VARCHAR(120) NOT NULL,
    `description` TEXT         NULL,
    `icon`        VARCHAR(60)  NOT NULL DEFAULT 'ph-flower-lotus',
    `status`      ENUM('active','hidden') NOT NULL DEFAULT 'active',
    `sort_order`  INT          NOT NULL DEFAULT 0,
    `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_product_types_code` (`code`),
    UNIQUE KEY `uk_product_types_slug` (`slug`),
    INDEX `idx_product_types_status_sort` (`status`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. BẢNG `attributes` (Thuộc tính động)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attributes` (
    `id`            INT AUTO_INCREMENT PRIMARY KEY,
    `name`          VARCHAR(150) NOT NULL,
    `code`          VARCHAR(80)  NOT NULL,
    `data_type`     ENUM('text','number','decimal','boolean','select','multi_select','date','textarea','dimension','image') NOT NULL DEFAULT 'text',
    `unit`          VARCHAR(40)  NULL,
    `description`   TEXT         NULL,
    `is_filterable` TINYINT(1)   NOT NULL DEFAULT 0,
    `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_attributes_code` (`code`),
    INDEX `idx_attributes_active_filter` (`is_active`, `is_filterable`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. BẢNG `attribute_options` (Lựa chọn của thuộc tính)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attribute_options` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `attribute_id` INT          NOT NULL,
    `option_label` VARCHAR(150) NOT NULL,
    `option_value` VARCHAR(150) NOT NULL,
    `sort_order`   INT          NOT NULL DEFAULT 0,
    `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY `uk_attr_option_val` (`attribute_id`, `option_value`),
    INDEX `idx_attr_options_sort` (`attribute_id`, `is_active`, `sort_order`),
    CONSTRAINT `fk_attr_options_attr` FOREIGN KEY (`attribute_id`) REFERENCES `attributes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. BẢNG `product_type_attributes` (Gán thuộc tính cho loại SP)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_type_attributes` (
    `id`              INT AUTO_INCREMENT PRIMARY KEY,
    `product_type_id` INT          NOT NULL,
    `attribute_id`    INT          NOT NULL,
    `is_required`     TINYINT(1)   NOT NULL DEFAULT 0,
    `is_filterable`   TINYINT(1)   NOT NULL DEFAULT 0,
    `is_visible`      TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`      INT          NOT NULL DEFAULT 0,
    `default_value`   VARCHAR(255) NULL,
    UNIQUE KEY `uk_ptype_attr` (`product_type_id`, `attribute_id`),
    INDEX `idx_pta_type_sort` (`product_type_id`, `sort_order`),
    CONSTRAINT `fk_pta_type` FOREIGN KEY (`product_type_id`) REFERENCES `product_types`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pta_attr` FOREIGN KEY (`attribute_id`) REFERENCES `attributes`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. BẢNG `product_attribute_values` (Giá trị thuộc tính của SP)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_attribute_values` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `product_id`   INT            NOT NULL,
    `attribute_id` INT            NOT NULL,
    `value_text`   TEXT           NULL,
    `value_number` DECIMAL(14,4)  NULL,
    `value_json`   TEXT           NULL,
    `created_at`   TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_prod_attr` (`product_id`, `attribute_id`),
    INDEX `idx_pav_attr_num` (`attribute_id`, `value_number`),
    INDEX `idx_pav_prod` (`product_id`),
    CONSTRAINT `fk_pav_prod` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pav_attr` FOREIGN KEY (`attribute_id`) REFERENCES `attributes`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. BẢNG `product_variants` (Biến thể sản phẩm)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_variants` (
    `id`                INT AUTO_INCREMENT PRIMARY KEY,
    `product_id`        INT            NOT NULL,
    `sku`               VARCHAR(60)    NOT NULL,
    `variant_name`      VARCHAR(150)   NOT NULL,
    `attributes_json`   TEXT           NULL,
    `price`             DECIMAL(12,2)  NOT NULL,
    `original_price`    DECIMAL(12,2)  NULL,
    `cost_price`        DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    `stock_quantity`    INT            NOT NULL DEFAULT 0,
    `reserved_quantity` INT            NOT NULL DEFAULT 0,
    `status`            ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `sort_order`        INT            NOT NULL DEFAULT 0,
    `created_at`        TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_product_variants_sku` (`sku`),
    INDEX `idx_pv_product_status` (`product_id`, `status`, `sort_order`),
    CONSTRAINT `fk_pv_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. BẢNG `product_images` (Thư viện ảnh sản phẩm)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_images` (
    `id`         INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT          NOT NULL,
    `variant_id` INT          NULL,
    `image_path` VARCHAR(500) NOT NULL,
    `alt_text`   VARCHAR(255) NULL,
    `is_primary` TINYINT(1)   NOT NULL DEFAULT 0,
    `sort_order` INT          NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pi_prod_sort` (`product_id`, `is_primary`, `sort_order`),
    CONSTRAINT `fk_pi_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pi_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. BẢNG `product_combo_items` (Thành phần Combo)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_combo_items` (
    `id`                   INT AUTO_INCREMENT PRIMARY KEY,
    `combo_product_id`     INT           NOT NULL,
    `component_product_id` INT           NULL,
    `component_variant_id` INT           NULL,
    `component_name`       VARCHAR(200)  NULL,
    `quantity`             DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    `unit`                 VARCHAR(50)   NULL,
    `notes`                VARCHAR(255)  NULL,
    `sort_order`           INT           NOT NULL DEFAULT 0,
    `created_at`           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pci_combo` (`combo_product_id`, `sort_order`),
    INDEX `idx_pci_comp` (`component_product_id`),
    CONSTRAINT `fk_pci_combo`     FOREIGN KEY (`combo_product_id`)     REFERENCES `products`(`id`)         ON DELETE CASCADE,
    CONSTRAINT `fk_pci_component` FOREIGN KEY (`component_product_id`) REFERENCES `products`(`id`)         ON DELETE RESTRICT,
    CONSTRAINT `fk_pci_variant`   FOREIGN KEY (`component_variant_id`) REFERENCES `product_variants`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. MỞ RỘNG BẢNG `products` AN TOÀN (Thêm product_type_id & các cột vận hành)
-- ----------------------------------------------------------------------------
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='product_type_id');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `product_type_id` INT NULL AFTER `category_id`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='reserved_quantity');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `reserved_quantity` INT NOT NULL DEFAULT 0 AFTER `stock_quantity`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='has_variants');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `has_variants` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='unit');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `unit` VARCHAR(50) NULL AFTER `reserved_quantity`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='prep_time');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `prep_time` VARCHAR(100) NULL AFTER `care_guide`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='delivery_conditions');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `delivery_conditions` VARCHAR(255) NULL AFTER `prep_time`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='replacement_policy');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `replacement_policy` VARCHAR(255) NULL AFTER `delivery_conditions`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='internal_note');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `internal_note` TEXT NULL AFTER `replacement_policy`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND COLUMN_NAME='updated_at');
SET @sql := IF(@col=0, 'ALTER TABLE `products` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND INDEX_NAME='idx_products_type');
SET @sql := IF(@idx=0, 'ALTER TABLE `products` ADD INDEX `idx_products_type` (`product_type_id`)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='products' AND CONSTRAINT_NAME='fk_products_type');
SET @sql := IF(@fk=0, 'ALTER TABLE `products` ADD CONSTRAINT `fk_products_type` FOREIGN KEY (`product_type_id`) REFERENCES `product_types`(`id`) ON DELETE RESTRICT', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ----------------------------------------------------------------------------
-- 10. MỞ RỘNG BẢNG `order_items` AN TOÀN (Thêm snapshot biến thể & customization_json)
-- ----------------------------------------------------------------------------
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='order_items' AND COLUMN_NAME='variant_id');
SET @sql := IF(@col=0, 'ALTER TABLE `order_items` ADD COLUMN `variant_id` INT NULL AFTER `product_id`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='order_items' AND COLUMN_NAME='variant_name');
SET @sql := IF(@col=0, 'ALTER TABLE `order_items` ADD COLUMN `variant_name` VARCHAR(150) NULL AFTER `product_name`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='order_items' AND COLUMN_NAME='variant_sku');
SET @sql := IF(@col=0, 'ALTER TABLE `order_items` ADD COLUMN `variant_sku` VARCHAR(60) NULL AFTER `product_sku`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='order_items' AND COLUMN_NAME='customization_json');
SET @sql := IF(@col=0, 'ALTER TABLE `order_items` ADD COLUMN `customization_json` TEXT NULL AFTER `total_price`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='order_items' AND CONSTRAINT_NAME='fk_order_items_variant');
SET @sql := IF(@fk=0, 'ALTER TABLE `order_items` ADD CONSTRAINT `fk_order_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants`(`id`) ON DELETE SET NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Bổ sung variant_id vào inventory_logs để theo dõi lịch sử kho theo từng biến thể
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='bloomora_db' AND TABLE_NAME='inventory_logs' AND COLUMN_NAME='variant_id');
SET @sql := IF(@col=0, 'ALTER TABLE `inventory_logs` ADD COLUMN `variant_id` INT NULL AFTER `product_id`', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET FOREIGN_KEY_CHECKS = 1;
