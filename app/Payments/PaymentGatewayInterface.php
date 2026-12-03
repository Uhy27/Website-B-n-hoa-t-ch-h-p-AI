<?php
declare(strict_types=1);

/**
 * Giao diện chuẩn cho mọi Cổng thanh toán / Nhà cung cấp tại Bloomora.
 * Giúp tách rời hoàn toàn Controller khỏi chi tiết ký số, API & Webhook từng hãng.
 */
interface PaymentGatewayInterface
{
    public function getProviderCode(): string;

    public function getDisplayName(): string;

    public function isConfigured(): bool;

    /**
     * Khởi tạo yêu cầu thanh toán (URL chuyển hướng hoặc QR chuyển khoản).
     */
    public function createPayment(array $order, array $payment, array $options = []): array;

    /**
     * Xác minh chữ ký và chuẩn hóa dữ liệu từ Webhook / IPN của nhà cung cấp.
     */
    public function verifyWebhook(array $headers, string $rawBody, array $params): array;

    /**
     * Xác minh chữ ký trên Return URL (chỉ dùng để hiển thị kết quả tạm trên trình duyệt).
     */
    public function verifyReturn(array $params): array;

    /**
     * Truy vấn chủ động trạng thái giao dịch từ máy chủ nhà cung cấp (nếu được hỗ trợ).
     */
    public function queryTransaction(array $payment): array;

    /**
     * Gửi yêu cầu hoàn tiền qua API nhà cung cấp (nếu được hỗ trợ).
     */
    public function refund(array $payment, array $refund, float $amount, string $reason): array;
}
