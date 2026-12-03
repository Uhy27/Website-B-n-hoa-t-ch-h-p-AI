<?php
declare(strict_types=1);

/**
 * Phương thức Thanh toán Tiền mặt Khi Nhận Hoa (COD).
 * Không bao giờ tự đánh dấu đã thanh toán khi mới tạo đơn.
 */
class CodProvider implements PaymentGatewayInterface
{
    public function getProviderCode(): string
    {
        return 'cod';
    }

    public function getDisplayName(): string
    {
        return 'Thanh toán khi nhận hoa (COD)';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function createPayment(array $order, array $payment, array $options = []): array
    {
        return [
            'success'      => true,
            'configured'   => true,
            'provider'     => 'cod',
            'payment_url'  => null,
            'qr_content'   => null,
            'qr_image_url' => null,
            'message'      => 'Đơn hàng COD được tạo. Nhân viên giao hàng sẽ thu tiền mặt khi giao hoa.',
        ];
    }

    public function verifyWebhook(array $headers, string $rawBody, array $params): array
    {
        return ['signature_valid' => false, 'status' => 'failed', 'response_message' => 'COD không sử dụng webhook từ bên thứ 3.'];
    }

    public function verifyReturn(array $params): array
    {
        return ['signature_valid' => false, 'status' => 'pending', 'response_message' => 'COD không sử dụng Return URL.'];
    }

    public function queryTransaction(array $payment): array
    {
        return ['success' => true, 'configured' => true, 'provider' => 'cod', 'status' => (string)$payment['status']];
    }

    public function refund(array $payment, array $refund, float $amount, string $reason): array
    {
        return [
            'success'       => true,
            'configured'    => true,
            'manual_payout' => true,
            'message'       => 'Đã ghi nhận hoàn trả tiền mặt / chuyển khoản cho đơn COD.',
        ];
    }
}
