-- ============================================================================
-- HỆ THỐNG THANH TOÁN TỰ ĐỘNG BLOOMORA — MIGRATION v6 (Idempotent)
-- Bảo toàn 100% đơn hàng, lịch sử và dữ liệu hiện có.
-- Hỗ trợ: payments, payment_transactions, payment_webhooks, refunds,
--         và mở rộng trạng thái đơn hàng/thanh toán trên bảng orders.
-- ============================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS bloomora_pay_add_col $$
CREATE PROCEDURE bloomora_pay_add_col(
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

-- 1. Mở rộng bảng `orders` an toàn (tương thích hoàn toàn với 25 đơn hàng cũ)
ALTER TABLE `orders`
    MODIFY COLUMN `payment_method` ENUM('cod','vietqr','vnpay','momo','bank_transfer') NOT NULL DEFAULT 'vietqr',
    MODIFY COLUMN `payment_status` ENUM('unpaid','pending','processing','paid','failed','expired','cancelled','refunded','partially_refunded') NOT NULL DEFAULT 'unpaid',
    MODIFY COLUMN `order_status` ENUM('pending_payment','confirmed','received','preparing','photo_ready','delivering','completed','cancelled') NOT NULL DEFAULT 'received' $$

CALL bloomora_pay_add_col('orders', 'payment_confirmed_at', "DATETIME NULL DEFAULT NULL AFTER `payment_status`") $$
CALL bloomora_pay_add_col('orders', 'paid_amount', "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `payment_confirmed_at`") $$
CALL bloomora_pay_add_col('orders', 'payment_expires_at', "DATETIME NULL DEFAULT NULL AFTER `paid_amount`") $$

DROP PROCEDURE IF EXISTS bloomora_pay_add_col $$

DELIMITER ;

-- 2. Bảng `payments` — lưu thông tin phiên thanh toán gắn với từng đơn hàng
CREATE TABLE IF NOT EXISTS `payments` (
    `id`                      INT(11) NOT NULL AUTO_INCREMENT,
    `order_id`                INT(11) NOT NULL,
    `payment_code`            VARCHAR(40) NOT NULL,
    `payment_method`          ENUM('cod','vietqr','vnpay','momo','bank_transfer') NOT NULL,
    `provider`                VARCHAR(50) NOT NULL,
    `amount`                  DECIMAL(12,2) NOT NULL,
    `refunded_amount`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `currency`                CHAR(3) NOT NULL DEFAULT 'VND',
    `status`                  ENUM('pending','processing','paid','failed','expired','cancelled','refunded','partially_refunded') NOT NULL DEFAULT 'pending',
    `provider_transaction_id` VARCHAR(120) NULL DEFAULT NULL,
    `transaction_reference`   VARCHAR(80) NOT NULL,
    `payment_url`             TEXT NULL,
    `qr_content`              TEXT NULL,
    `qr_image_url`            VARCHAR(500) NULL DEFAULT NULL,
    `is_sandbox`              TINYINT(1) NOT NULL DEFAULT 1,
    `needs_reconciliation`    TINYINT(1) NOT NULL DEFAULT 0,
    `reconciliation_note`     VARCHAR(255) NULL DEFAULT NULL,
    `meta_json`               LONGTEXT NULL,
    `paid_at`                 DATETIME NULL DEFAULT NULL,
    `expired_at`              DATETIME NULL DEFAULT NULL,
    `created_at`              TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`              TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_payments_code` (`payment_code`),
    UNIQUE KEY `uk_payments_tx_ref` (`transaction_reference`),
    UNIQUE KEY `uk_payments_provider_tx` (`provider`, `provider_transaction_id`),
    KEY `idx_payments_order` (`order_id`),
    KEY `idx_payments_status` (`status`, `created_at`),
    CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Bảng `payment_transactions` — nhật ký từng lần khởi tạo/gửi/nhận kết quả thanh toán
CREATE TABLE IF NOT EXISTS `payment_transactions` (
    `id`                      INT(11) NOT NULL AUTO_INCREMENT,
    `payment_id`              INT(11) NOT NULL,
    `transaction_reference`   VARCHAR(80) NOT NULL,
    `provider_transaction_id` VARCHAR(120) NULL DEFAULT NULL,
    `amount`                  DECIMAL(12,2) NOT NULL,
    `transaction_type`        ENUM('create','return','webhook','query','retry','manual_verify','refund','reconcile') NOT NULL DEFAULT 'create',
    `status`                  VARCHAR(40) NOT NULL,
    `response_code`           VARCHAR(50) NULL DEFAULT NULL,
    `response_message`        VARCHAR(255) NULL DEFAULT NULL,
    `request_payload`         LONGTEXT NULL,
    `response_payload`        LONGTEXT NULL,
    `created_at`              TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ptx_payment` (`payment_id`, `created_at`),
    KEY `idx_ptx_ref` (`transaction_reference`),
    CONSTRAINT `fk_ptx_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Bảng `payment_webhooks` — lưu toàn bộ Webhook/IPN để đối soát & chống xử lý trùng lặp
CREATE TABLE IF NOT EXISTS `payment_webhooks` (
    `id`                      INT(11) NOT NULL AUTO_INCREMENT,
    `provider`                VARCHAR(50) NOT NULL,
    `event_id`                VARCHAR(120) NULL DEFAULT NULL,
    `transaction_reference`   VARCHAR(80) NULL DEFAULT NULL,
    `provider_transaction_id` VARCHAR(120) NULL DEFAULT NULL,
    `payload`                 LONGTEXT NOT NULL,
    `signature_valid`         TINYINT(1) NOT NULL DEFAULT 0,
    `processing_status`       ENUM('received','processed','duplicate','ignored','failed') NOT NULL DEFAULT 'received',
    `http_status`             INT(11) NOT NULL DEFAULT 200,
    `error_message`           TEXT NULL,
    `source_ip`               VARCHAR(45) NULL DEFAULT NULL,
    `received_at`             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_at`            DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_webhook_provider_event` (`provider`, `event_id`),
    KEY `idx_webhook_tx_ref` (`transaction_reference`),
    KEY `idx_webhook_status` (`provider`, `processing_status`, `received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Bảng `refunds` — quản lý yêu cầu & lịch sử hoàn tiền toàn phần / một phần
CREATE TABLE IF NOT EXISTS `refunds` (
    `id`                 INT(11) NOT NULL AUTO_INCREMENT,
    `payment_id`         INT(11) NOT NULL,
    `order_id`           INT(11) NOT NULL,
    `refund_reference`   VARCHAR(80) NOT NULL,
    `amount`             DECIMAL(12,2) NOT NULL,
    `reason`             VARCHAR(255) NOT NULL,
    `status`             ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
    `provider_refund_id` VARCHAR(120) NULL DEFAULT NULL,
    `requested_by`       INT(11) NULL DEFAULT NULL,
    `notes`              TEXT NULL,
    `created_at`         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at`       DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_refund_ref` (`refund_reference`),
    KEY `idx_refund_payment` (`payment_id`),
    KEY `idx_refund_order` (`order_id`),
    CONSTRAINT `fk_refund_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_refund_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Đồng bộ lịch sử thanh toán cho các đơn hàng cũ chưa có bản ghi trong `payments`
INSERT INTO `payments` (
    `order_id`, `payment_code`, `payment_method`, `provider`, `amount`, `refunded_amount`,
    `currency`, `status`, `transaction_reference`, `is_sandbox`, `paid_at`, `created_at`
)
SELECT
    o.id,
    CONCAT('PAY', o.order_code),
    o.payment_method,
    CASE
        WHEN o.payment_method = 'cod' THEN 'cod'
        WHEN o.payment_method = 'vnpay' THEN 'vnpay'
        WHEN o.payment_method = 'momo' THEN 'momo'
        ELSE 'bank_transfer'
    END,
    o.total_amount,
    CASE WHEN o.payment_status = 'refunded' THEN o.total_amount ELSE 0.00 END,
    'VND',
    CASE
        WHEN o.payment_status = 'paid' THEN 'paid'
        WHEN o.payment_status = 'refunded' THEN 'refunded'
        WHEN o.order_status = 'cancelled' THEN 'cancelled'
        ELSE 'pending'
    END,
    CONCAT('BM', o.order_code),
    1,
    CASE WHEN o.payment_status IN ('paid','refunded') THEN o.created_at ELSE NULL END,
    o.created_at
FROM `orders` o
LEFT JOIN `payments` p ON p.order_id = o.id
WHERE p.id IS NULL;

UPDATE `orders`
SET `paid_amount` = `total_amount`,
    `payment_confirmed_at` = COALESCE(`payment_confirmed_at`, `created_at`)
WHERE `payment_status` = 'paid' AND `paid_amount` = 0;
