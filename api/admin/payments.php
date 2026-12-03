<?php
declare(strict_types=1);

/**
 * BLOOMORA ADMIN 2.0 - QUẢN LÝ THANH TOÁN, ĐỐI SOÁT, WEBHOOK & HOÀN TIỀN
 * GET  /api/admin/payments.php?id=X             - Chi tiết giao dịch + lịch sử + webhook + hoàn tiền
 * GET  /api/admin/payments.php?export=csv       - Xuất báo cáo giao dịch CSV (UTF-8 BOM)
 * GET  /api/admin/payments.php                  - Dashboard tài chính + danh sách giao dịch (có lọc)
 * POST /api/admin/payments.php                  - Xác nhận COD / Đối soát thủ công / Hoàn tiền / Query cổng
 */
require_once __DIR__ . '/../../core/bootstrap.php';
require_admin_auth();

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $adminId = (int)($_SESSION['user_id'] ?? 0);

    // =========================================================================
    // GET: Chi tiết giao dịch, Xuất CSV, hoặc Dashboard + Danh sách có lọc
    // =========================================================================
    if ($method === 'GET') {
        $detailId = (int)($_GET['payment_id'] ?? ($_GET['id'] ?? 0));
        if ($detailId > 0) {
            $st = $pdo->prepare("
                SELECT p.*, o.order_code, o.sender_name, o.sender_phone, o.receiver_name, o.receiver_phone,
                       o.order_status, o.payment_status AS order_payment_status, o.total_amount AS order_total_amount,
                       o.created_at AS order_created_at
                FROM payments p
                INNER JOIN orders o ON o.id = p.order_id
                WHERE p.id = :id
                LIMIT 1
            ");
            $st->execute([':id' => $detailId]);
            $pay = $st->fetch(PDO::FETCH_ASSOC);
            if (!$pay) {
                json_response(['success' => false, 'message' => 'Không tìm thấy giao dịch thanh toán.'], 404);
            }

            $txSt = $pdo->prepare("SELECT * FROM payment_transactions WHERE payment_id = :pid ORDER BY id DESC");
            $txSt->execute([':pid' => $detailId]);
            $txList = $txSt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($txList as &$tx) {
                if (!empty($tx['request_payload'])) {
                    $dec = json_decode((string)$tx['request_payload'], true);
                    if (is_array($dec)) $tx['request_payload'] = bloomora_mask_sensitive_payload($dec);
                }
                if (!empty($tx['response_payload'])) {
                    $dec = json_decode((string)$tx['response_payload'], true);
                    if (is_array($dec)) $tx['response_payload'] = bloomora_mask_sensitive_payload($dec);
                }
            }
            unset($tx);

            $whSt = $pdo->prepare("
                SELECT * FROM payment_webhooks
                WHERE transaction_reference = :ref OR transaction_reference = :oc
                ORDER BY id DESC LIMIT 30
            ");
            $whSt->execute([':ref' => $pay['transaction_reference'], ':oc' => $pay['order_code']]);
            $whList = $whSt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($whList as &$wh) {
                if (!empty($wh['payload'])) {
                    $dec = json_decode((string)$wh['payload'], true);
                    if (is_array($dec)) $wh['payload'] = bloomora_mask_sensitive_payload($dec);
                }
            }
            unset($wh);

            $rfSt = $pdo->prepare("SELECT * FROM refunds WHERE payment_id = :pid ORDER BY id DESC");
            $rfSt->execute([':pid' => $detailId]);
            $refundList = $rfSt->fetchAll(PDO::FETCH_ASSOC);

            json_response([
                'success' => true,
                'data' => [
                    'payment'      => $pay,
                    'transactions' => $txList,
                    'webhooks'     => $whList,
                    'refunds'      => $refundList,
                ]
            ]);
        }

        // Lọc danh sách giao dịch
        $methodFilter   = trim((string)($_GET['payment_method'] ?? 'all'));
        $providerFilter = trim((string)($_GET['provider'] ?? 'all'));
        $statusFilter   = trim((string)($_GET['payment_status'] ?? ($_GET['status'] ?? 'all')));
        $dateFrom       = trim((string)($_GET['date_from'] ?? ''));
        $dateTo         = trim((string)($_GET['date_to'] ?? ''));
        $reconcileOnly  = (($_GET['reconcile_only'] ?? '0') === '1');
        $search         = trim((string)($_GET['search'] ?? ''));
        $page           = max(1, (int)($_GET['page'] ?? 1));
        $limit          = max(1, min(200, (int)($_GET['limit'] ?? 30)));
        $offset         = ($page - 1) * $limit;

        $where = [];
        $params = [];

        if ($methodFilter !== '' && $methodFilter !== 'all') {
            $where[] = 'p.payment_method = :pm';
            $params[':pm'] = $methodFilter;
        }
        if ($providerFilter !== '' && $providerFilter !== 'all') {
            $where[] = 'p.provider = :pv';
            $params[':pv'] = $providerFilter;
        }
        if ($statusFilter !== '' && $statusFilter !== 'all') {
            if ($statusFilter === 'unpaid') {
                $where[] = "p.status IN ('pending','processing','failed','expired')";
            } else {
                $where[] = 'p.status = :ps';
                $params[':ps'] = $statusFilter;
            }
        }
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'DATE(p.created_at) >= :dfrom';
            $params[':dfrom'] = $dateFrom;
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'DATE(p.created_at) <= :dto';
            $params[':dto'] = $dateTo;
        }
        if ($reconcileOnly) {
            $where[] = 'p.needs_reconciliation = 1';
        }
        if ($search !== '') {
            $where[] = '(o.order_code LIKE :s1 OR p.payment_code LIKE :s2 OR p.transaction_reference LIKE :s3 OR COALESCE(p.provider_transaction_id, "") LIKE :s4 OR o.sender_name LIKE :s5 OR o.receiver_phone LIKE :s6)';
            $kw = "%{$search}%";
            for ($i = 1; $i <= 6; $i++) {
                $params[":s{$i}"] = $kw;
            }
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        // Xuất CSV báo cáo đối soát
        if (($_GET['export'] ?? '') === 'csv') {
            $expSql = "
                SELECT p.payment_code, p.transaction_reference, p.provider_transaction_id, o.order_code,
                       o.sender_name, o.sender_phone, p.payment_method, p.provider, p.amount, p.refunded_amount,
                       p.status, o.order_status, p.needs_reconciliation, p.reconciliation_note, p.paid_at, p.created_at
                FROM payments p
                INNER JOIN orders o ON o.id = p.order_id
                {$whereSql}
                ORDER BY p.id DESC
                LIMIT 2000
            ";
            $est = $pdo->prepare($expSql);
            $est->execute($params);
            $rows = $est->fetchAll(PDO::FETCH_ASSOC);

            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="bloomora_payments_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Mã Thanh Toán', 'Mã Tham Chiếu', 'Mã GD Nhà Cung Cấp', 'Mã Đơn', 'Khách Hàng', 'SĐT', 'Phương Thức', 'Nhà Cung Cấp', 'Số Tiền', 'Đã Hoàn', 'Trạng Thái TT', 'Trạng Thái Đơn', 'Cần Đối Soát', 'Ghi Chú Đối Soát', 'Thời Điểm TT', 'Ngày Tạo']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['payment_code'], $r['transaction_reference'], $r['provider_transaction_id'], $r['order_code'],
                    $r['sender_name'], $r['sender_phone'], $r['payment_method'], $r['provider'],
                    $r['amount'], $r['refunded_amount'], $r['status'], $r['order_status'],
                    $r['needs_reconciliation'] ? 'Có' : 'Không', $r['reconciliation_note'],
                    $r['paid_at'], $r['created_at'],
                ]);
            }
            fclose($out);
            exit;
        }

        $cStmt = $pdo->prepare("SELECT COUNT(*) FROM payments p INNER JOIN orders o ON o.id = p.order_id {$whereSql}");
        $cStmt->execute($params);
        $total = (int)$cStmt->fetchColumn();

        // Dashboard thống kê tài chính chính xác trên bảng payments
        $summary = $pdo->query("
            SELECT
                COALESCE(SUM(CASE WHEN status IN ('paid','partially_refunded') THEN amount - refunded_amount ELSE 0 END), 0) AS total_collected,
                COALESCE(SUM(CASE WHEN provider = 'cod' AND status IN ('pending','processing') THEN amount ELSE 0 END), 0) AS pending_cod,
                COALESCE(SUM(refunded_amount), 0) AS total_refunded,
                COUNT(CASE WHEN status IN ('paid','partially_refunded') THEN 1 END) AS count_paid,
                COUNT(CASE WHEN status IN ('pending','processing') THEN 1 END) AS count_pending,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) AS count_failed,
                COUNT(CASE WHEN status = 'expired' THEN 1 END) AS count_expired,
                COUNT(CASE WHEN needs_reconciliation = 1 THEN 1 END) AS count_reconcile
            FROM payments
        ")->fetch(PDO::FETCH_ASSOC);

        $byMethod = $pdo->query("
            SELECT provider,
                   COUNT(*) AS tx_count,
                   COUNT(CASE WHEN status IN ('paid','partially_refunded') THEN 1 END) AS paid_count,
                   COALESCE(SUM(CASE WHEN status IN ('paid','partially_refunded') THEN amount - refunded_amount ELSE 0 END), 0) AS paid_amount
            FROM payments
            GROUP BY provider
        ")->fetchAll(PDO::FETCH_ASSOC);

        $dailyRevenue = $pdo->query("
            SELECT DATE(COALESCE(paid_at, created_at)) AS pay_date,
                   COUNT(*) AS tx_count,
                   COALESCE(SUM(amount - refunded_amount), 0) AS net_amount
            FROM payments
            WHERE status IN ('paid','partially_refunded')
              AND COALESCE(paid_at, created_at) >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
            GROUP BY DATE(COALESCE(paid_at, created_at))
            ORDER BY pay_date ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $sql = "
            SELECT p.*,
                   o.order_code, o.sender_name, o.sender_phone, o.receiver_name, o.receiver_phone,
                   o.subtotal, o.shipping_fee, o.discount_amount, o.total_amount,
                   o.order_status, o.payment_status AS order_payment_status, o.voucher_code
            FROM payments p
            INNER JOIN orders o ON o.id = p.order_id
            {$whereSql}
            ORDER BY p.needs_reconciliation DESC, p.id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $cfg = bloomora_payment_config();
        $gatewayHealth = [
            'env'               => $cfg['env'],
            'sandbox_simulator' => (bool)$cfg['sandbox_simulator'],
            'bank_transfer'     => (new BankTransferProvider($cfg, $pdo))->isConfigured(),
            'vnpay'             => (new VNPayProvider($cfg))->isConfigured(),
            'momo'              => (new MoMoProvider($cfg))->isConfigured(),
        ];

        json_response([
            'success'       => true,
            'summary'       => $summary,
            'by_method'     => $byMethod,
            'daily_revenue' => $dailyRevenue,
            'gateway_health'=> $gatewayHealth,
            'data'          => [
                'total' => $total,
                'page'  => $page,
                'limit' => $limit,
                'items' => $items,
            ]
        ]);
    }

    // =========================================================================
    // POST: Hành động đối soát, xác nhận thu COD, hoàn tiền & truy vấn cổng
    // =========================================================================
    if ($method === 'POST') {
        $in = get_json_input();
        $action  = trim((string)($in['action'] ?? ''));
        $orderId = (int)($in['orderId'] ?? ($in['order_id'] ?? 0));
        $payId   = (int)($in['paymentId'] ?? ($in['payment_id'] ?? 0));
        $note    = trim((string)($in['note'] ?? ($in['reason'] ?? '')));

        if ($orderId <= 0 && $payId > 0) {
            $st = $pdo->prepare("SELECT order_id FROM payments WHERE id = :pid LIMIT 1");
            $st->execute([':pid' => $payId]);
            $orderId = (int)$st->fetchColumn();
        }

        if ($action === 'confirm_cod') {
            $res = PaymentReconciliationService::confirmCodCollection($pdo, $orderId, $adminId, $note);
            json_response(['success' => true, 'message' => $res['message']]);
        }

        if ($action === 'manual_reconcile' || $action === 'verify_payment') {
            $bankRef = trim((string)($in['bankRef'] ?? ($in['provider_transaction_id'] ?? '')));
            if ($bankRef === '') {
                json_response(['success' => false, 'message' => 'Bắt buộc nhập mã giao dịch / mã tham chiếu sao kê ngân hàng để đảm bảo tính minh bạch đối soát.'], 400);
            }
            $res = PaymentReconciliationService::manualReconcileVerify($pdo, $orderId, $adminId, $bankRef, $note ?: 'Đối soát khớp sao kê ngân hàng');
            json_response(['success' => true, 'message' => $res['message']]);
        }

        if ($action === 'refund' || $action === 'refund_payment') {
            $refundAmt = isset($in['amount']) && $in['amount'] !== '' ? (float)$in['amount'] : 0.0;
            $res = RefundService::createRefund($pdo, $orderId, $refundAmt, $note ?: 'Hoàn tiền theo yêu cầu quản trị viên', $adminId);
            json_response(['success' => true, 'message' => $res['message'], 'data' => $res]);
        }

        if ($action === 'query_provider' && $payId > 0) {
            $pSt = $pdo->prepare("SELECT * FROM payments WHERE id = :pid LIMIT 1");
            $pSt->execute([':pid' => $payId]);
            $pay = $pSt->fetch(PDO::FETCH_ASSOC);
            if (!$pay) {
                json_response(['success' => false, 'message' => 'Giao dịch không tồn tại.'], 404);
            }
            $prov = PaymentService::resolveProvider($pdo, (string)$pay['provider']);
            $qRes = $prov->queryTransaction($pay);
            json_response(['success' => !empty($qRes['success']), 'data' => $qRes, 'message' => $qRes['message'] ?? 'Đã truy vấn trạng thái từ nhà cung cấp.']);
        }

        json_response(['success' => false, 'message' => 'Hành động không được hỗ trợ.'], 400);
    }

    json_response(['success' => false, 'message' => 'Phương thức HTTP không được hỗ trợ.'], 405);
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Admin Payments Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => $e->getMessage() ?: 'Lỗi hệ thống đối soát thanh toán.'], 500);
}
