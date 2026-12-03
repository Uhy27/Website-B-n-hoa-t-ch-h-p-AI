-- ============================================================================
-- PHƯƠNG ÁN ROLLBACK AN TOÀN CHO HỆ THỐNG THANH TOÁN v6
-- Chỉ sử dụng khi cần gỡ bỏ hoàn toàn các bảng thanh toán v6.
-- Lưu ý: Không xóa dữ liệu đơn hàng cũ trên bảng `orders`.
-- ============================================================================

DROP TABLE IF EXISTS `refunds`;
DROP TABLE IF EXISTS `payment_webhooks`;
DROP TABLE IF EXISTS `payment_transactions`;
DROP TABLE IF EXISTS `payments`;

ALTER TABLE `orders`
    MODIFY COLUMN `payment_method` ENUM('cod','vietqr','momo','bank_transfer') NOT NULL DEFAULT 'vietqr',
    MODIFY COLUMN `payment_status` ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'paid',
    MODIFY COLUMN `order_status` ENUM('received','preparing','photo_ready','delivering','completed','cancelled') NOT NULL DEFAULT 'delivering';
