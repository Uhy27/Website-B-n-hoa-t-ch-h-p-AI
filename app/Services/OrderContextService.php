<?php
declare(strict_types=1);

/**
 * Bloomora - Order & Store Policy Context Service (Read-Only)
 * Chỉ truy xuất đơn hàng thuộc user đang đăng nhập ($_SESSION['user_id']), không cho phép sửa/hủy/thanh toán tự động.
 */
class OrderContextService
{
    private PDO $pdo;
    private KnowledgeService $knowledge;

    private const ORDER_STATUS_LABELS = [
        'pending_payment' => 'Chờ thanh toán',
        'confirmed'       => 'Đã xác nhận',
        'received'        => 'Đã tiếp nhận',
        'preparing'       => 'Đang cắm hoa & chuẩn bị',
        'photo_ready'     => 'Đã có ảnh thành phẩm gửi khách',
        'delivering'      => 'Đang trên đường giao',
        'completed'       => 'Đã giao hoàn tất',
        'cancelled'       => 'Đã hủy',
    ];

    private const PAYMENT_STATUS_LABELS = [
        'unpaid'             => 'Chưa thanh toán',
        'pending'            => 'Đang chờ xác nhận',
        'processing'         => 'Đang xử lý',
        'paid'               => 'Đã thanh toán',
        'failed'             => 'Thanh toán thất bại',
        'expired'            => 'Quá hạn thanh toán',
        'cancelled'          => 'Đã hủy thanh toán',
        'refunded'           => 'Đã hoàn tiền',
        'partially_refunded' => 'Hoàn tiền một phần',
    ];

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDBConnection();
        $this->knowledge = new KnowledgeService($this->pdo);
    }

    /**
     * Tra cứu đơn hàng cá nhân của đúng user đang đăng nhập.
     * Tuyệt đối từ chối khi chưa có session user_id hợp lệ.
     */
    public function getCustomerOrders(?int $userId, ?string $orderCode = null, int $limit = 5): array
    {
        if ($userId === null || $userId <= 0) {
            return [
                'authenticated' => false,
                'orders'        => [],
                'notice'        => 'Khách hàng chưa đăng nhập tài khoản Bloomora. Cần mời khách đăng nhập bằng tài khoản đã đặt hàng để tra cứu an toàn.',
            ];
        }

        $limit = max(1, min(10, $limit));
        $sql = "SELECT id, order_code, receiver_name, city, delivery_date, delivery_time_slot,
                       subtotal, shipping_fee, discount_amount, total_amount,
                       payment_method, payment_status, order_status, created_at
                FROM orders
                WHERE user_id = :uid ";
        $params = [':uid' => $userId];

        $cleanCode = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', trim((string)$orderCode)) ?? '');
        if ($cleanCode !== '') {
            $sql .= "AND order_code LIKE :ocode ";
            $params[':ocode'] = '%' . $cleanCode . '%';
        }

        $sql .= "ORDER BY created_at DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if (empty($rows)) {
            return [
                'authenticated' => true,
                'orders'        => [],
                'notice'        => $cleanCode !== ''
                    ? "Không tìm thấy đơn hàng có mã '{$cleanCode}' thuộc tài khoản này."
                    : 'Tài khoản này hiện chưa có đơn hàng nào tại Bloomora.',
            ];
        }

        $orderIds = array_map(fn($r) => (int)$r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $itemStmt = $this->pdo->prepare(
            "SELECT order_id, product_name, variant_name, quantity, total_price
             FROM order_items
             WHERE order_id IN ($placeholders)"
        );
        $itemStmt->execute($orderIds);

        $itemsByOrder = [];
        foreach ($itemStmt->fetchAll() as $it) {
            $oid = (int)$it['order_id'];
            $label = $it['product_name'];
            if (!empty($it['variant_name'])) {
                $label .= ' (' . $it['variant_name'] . ')';
            }
            $itemsByOrder[$oid][] = [
                'name'        => $label,
                'quantity'    => (int)$it['quantity'],
                'total_price' => number_format((float)$it['total_price'], 0, ',', '.') . 'đ',
            ];
        }

        $orders = [];
        foreach ($rows as $row) {
            $oid = (int)$row['id'];
            $os = (string)$row['order_status'];
            $ps = (string)$row['payment_status'];
            $orders[] = [
                'order_code'           => $row['order_code'],
                'receiver_name'        => $row['receiver_name'],
                'city'                 => $row['city'],
                'delivery_date'        => $row['delivery_date'],
                'delivery_time_slot'   => $row['delivery_time_slot'],
                'total_amount'         => number_format((float)$row['total_amount'], 0, ',', '.') . 'đ',
                'payment_method'       => strtoupper((string)$row['payment_method']),
                'payment_status'       => $ps,
                'payment_status_label' => self::PAYMENT_STATUS_LABELS[$ps] ?? $ps,
                'order_status'         => $os,
                'order_status_label'   => self::ORDER_STATUS_LABELS[$os] ?? $os,
                'created_at'           => $row['created_at'],
                'items'                => $itemsByOrder[$oid] ?? [],
            ];
        }

        return [
            'authenticated' => true,
            'orders'        => $orders,
        ];
    }

    /**
     * Lấy thông tin liên hệ, giờ mở cửa, giao hàng, thanh toán & chính sách từ DB.
     */
    public function getShopInfoAndPolicies(string $topic = ''): array
    {
        $storeMeta = [];
        try {
            $stmt = $this->pdo->query("SELECT key_name, key_value FROM store_settings");
            foreach ($stmt->fetchAll() as $row) {
                $k = strtolower((string)$row['key_name']);
                // Bỏ qua mọi khóa nhạy cảm nếu có trong store_settings
                if (preg_match('/secret|token|password|api_key|private|signature/', $k)) {
                    continue;
                }
                $storeMeta[$row['key_name']] = $row['key_value'];
            }
        } catch (Throwable $e) {
            // Bỏ qua nếu không đọc được store_settings
        }

        // Lấy hotline / settings từ ai_settings
        $aiSettings = [];
        try {
            $aStmt = $this->pdo->query(
                "SELECT setting_key, setting_value
                 FROM ai_settings
                 WHERE setting_key IN ('shop_hotline', 'shop_address', 'opening_hours')"
            );
            foreach ($aStmt->fetchAll() as $row) {
                $aiSettings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
        }

        $policies = [];
        $cleanTopic = trim($topic);
        if ($cleanTopic !== '') {
            $single = $this->knowledge->getPolicy($cleanTopic);
            if ($single) {
                $policies[] = [
                    'title'   => $single['title'],
                    'content' => $single['content'],
                ];
            }
        }
        if (empty($policies)) {
            $rows = $this->knowledge->search('', 'policy');
            foreach ($rows as $row) {
                $policies[] = [
                    'title'   => $row['title'],
                    'content' => $row['content'],
                ];
            }
        }

        return [
            'store_info' => array_merge($aiSettings, $storeMeta),
            'policies'   => $policies,
        ];
    }
}
