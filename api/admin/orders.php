<?php
declare(strict_types=1);
/**
 * API Quản trị Đơn hàng - Bloomora Admin 2.0
 * Liệt kê, lọc, xem chi tiết, dữ liệu in hóa đơn & cập nhật trạng thái kèm hoàn kho/voucher an toàn khi hủy đơn
 */
require_once __DIR__ . '/../../core/bootstrap.php';
require_admin_auth();

try {
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Chi tiết 1 đơn hàng cụ thể (kèm lịch sử tiến trình & QC)
        $singleId = (int)($_GET['id'] ?? 0);
        if ($singleId > 0) {
            $stmt = $pdo->prepare("
                SELECT o.*, u_f.full_name AS florist_name, u_s.full_name AS shipper_name
                FROM orders o
                LEFT JOIN users u_f ON u_f.id = o.assigned_florist_id
                LEFT JOIN users u_s ON u_s.id = o.assigned_shipper_id
                WHERE o.id = :id
            ");
            $stmt->execute([':id' => $singleId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                json_response(['success' => false, 'message' => 'Không tìm thấy đơn hàng.'], 404);
            }

            // Lấy danh sách sản phẩm trong đơn
            $itStmt = $pdo->prepare("
                SELECT oi.*, p.thumbnail, p.primary_flower, p.color_name
                FROM order_items oi
                LEFT JOIN products p ON p.id = oi.product_id
                WHERE oi.order_id = :oid
            ");
            $itStmt->execute([':oid' => $singleId]);
            $order['items'] = $itStmt->fetchAll(PDO::FETCH_ASSOC);

            // Lịch sử trạng thái đơn
            $hStmt = $pdo->prepare("
                SELECT h.*, u.full_name AS created_by_name
                FROM order_status_history h
                LEFT JOIN users u ON u.id = h.created_by
                WHERE h.order_id = :oid
                ORDER BY h.id ASC
            ");
            $hStmt->execute([':oid' => $singleId]);
            $order['history'] = $hStmt->fetchAll(PDO::FETCH_ASSOC);

            // Kiểm định chất lượng QC gần nhất
            $qcStmt = $pdo->prepare("
                SELECT qc.*, u.full_name AS checker_name
                FROM order_quality_checks qc
                LEFT JOIN users u ON u.id = qc.checked_by
                WHERE qc.order_id = :oid
                ORDER BY qc.id DESC LIMIT 1
            ");
            $qcStmt->execute([':oid' => $singleId]);
            $order['quality_check'] = $qcStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            // Phiên thanh toán & lịch sử hoàn tiền gắn với đơn
            $payStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = :oid ORDER BY id DESC LIMIT 1");
            $payStmt->execute([':oid' => $singleId]);
            $payRow = $payStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($payRow) {
                $txSt = $pdo->prepare("SELECT id, transaction_reference, provider_transaction_id, amount, transaction_type, status, response_code, response_message, created_at FROM payment_transactions WHERE payment_id = :pid ORDER BY id DESC");
                $txSt->execute([':pid' => (int)$payRow['id']]);
                $payRow['transactions'] = $txSt->fetchAll(PDO::FETCH_ASSOC);
                $rfSt = $pdo->prepare("SELECT * FROM refunds WHERE order_id = :oid ORDER BY id DESC");
                $rfSt->execute([':oid' => $singleId]);
                $payRow['refunds'] = $rfSt->fetchAll(PDO::FETCH_ASSOC);
            }
            $order['payment'] = $payRow;

            json_response(['success' => true, 'data' => $order]);
        }

        // Lọc danh sách đơn hàng
        $status = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
        $paymentStatus = isset($_GET['payment_status']) ? trim((string)$_GET['payment_status']) : '';
        $paymentMethod = isset($_GET['payment_method']) ? trim((string)$_GET['payment_method']) : '';
        $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
        $deliveryDate = isset($_GET['delivery_date']) ? trim((string)$_GET['delivery_date']) : '';

        $where = [];
        $params = [];

        if ($status !== '' && $status !== 'all') {
            $where[] = 'o.order_status = :status';
            $params[':status'] = $status;
        }

        if ($paymentStatus !== '' && $paymentStatus !== 'all') {
            $where[] = 'o.payment_status = :pstatus';
            $params[':pstatus'] = $paymentStatus;
        }

        if ($paymentMethod !== '' && $paymentMethod !== 'all') {
            $where[] = 'o.payment_method = :pmethod';
            $params[':pmethod'] = $paymentMethod;
        }

        if ($deliveryDate !== '') {
            $where[] = 'o.delivery_date = :ddate';
            $params[':ddate'] = $deliveryDate;
        }

        if ($search !== '') {
            $where[] = '(o.order_code LIKE :s1 OR o.sender_name LIKE :s2 OR o.receiver_name LIKE :s3 OR o.receiver_phone LIKE :s4)';
            $params[':s1'] = "%$search%";
            $params[':s2'] = "%$search%";
            $params[':s3'] = "%$search%";
            $params[':s4'] = "%$search%";
        }

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT o.id, o.order_code, o.user_id, o.sender_name, o.sender_phone, o.is_anonymous,
                   o.receiver_name, o.receiver_phone, o.receiver_address, o.city,
                   o.delivery_date, o.delivery_time_slot, o.card_message, o.ribbon_message,
                   o.voucher_code, o.subtotal, o.shipping_fee, o.discount_amount, o.total_amount, 
                   o.payment_method, o.payment_status, o.order_status, o.photo_proof, o.created_at,
                   o.assigned_florist_id, o.assigned_shipper_id,
                   u_f.full_name AS florist_name, u_s.full_name AS shipper_name
            FROM orders o
            LEFT JOIN users u_f ON u_f.id = o.assigned_florist_id
            LEFT JOIN users u_s ON u_s.id = o.assigned_shipper_id
            $whereSql 
            ORDER BY o.id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($orders)) {
            $ids = array_column($orders, 'id');
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $it = $pdo->prepare("SELECT order_id, product_id, variant_id, product_name, variant_name, variant_sku, product_sku, unit_price, quantity, total_price, customization_json FROM order_items WHERE order_id IN ($ph)");
            $it->execute($ids);
            $by = [];
            foreach ($it->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $by[$row['order_id']][] = $row;
            }
            foreach ($orders as &$o) {
                $o['items'] = $by[$o['id']] ?? [];
                $o['voucher_code'] = $o['voucher_code'] ?? null;
            }
        }

        json_response(['success' => true, 'count' => count($orders), 'data' => $orders]);
    }

    if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'PATCH'], true)) {
        $input = get_json_input();
        $orderId = (int)($input['orderId'] ?? ($input['id'] ?? ($_GET['id'] ?? 0)));
        $newStatus = trim((string)($input['status'] ?? ''));
        $photoProof = array_key_exists('photoProof', $input) ? trim((string)$input['photoProof']) : null;
        $note = trim((string)($input['note'] ?? 'Cập nhật trạng thái bởi quản trị viên'));
        $adminId = (int)($_SESSION['user_id'] ?? 0);
        $valid = ['pending_payment', 'confirmed', 'received', 'preparing', 'photo_ready', 'delivering', 'completed', 'cancelled'];

        if ($orderId <= 0 || !in_array($newStatus, $valid, true)) {
            json_response(['success' => false, 'message' => 'Mã đơn hàng hoặc trạng thái không hợp lệ.'], 400);
        }

        $pdo->beginTransaction();
        $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id FOR UPDATE");
        $oStmt->execute([':id' => $orderId]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Đơn hàng không tồn tại.'], 404);
        }
        $oldStatus = $order['order_status'];

        // Bảo vệ nguyên tắc: Không tự động hủy đơn đã thanh toán nếu Admin chưa xác nhận rõ
        if ($newStatus === 'cancelled' && ($order['payment_status'] ?? '') === 'paid' && empty($input['confirm_cancel_paid'])) {
            $pdo->rollBack();
            json_response([
                'success' => false,
                'code'    => 'CONFIRM_CANCEL_PAID',
                'message' => "Đơn hàng #{$order['order_code']} đã được thanh toán. Vui lòng xác nhận hủy đơn (sau khi hủy cần xử lý hoàn tiền riêng qua mục Hoàn tiền)."
            ], 409);
        }

        $updateSql = "UPDATE orders SET order_status = :status";
        $params = [':status' => $newStatus, ':id' => $orderId];

        if ($photoProof !== null && $photoProof !== '') {
            $updateSql .= ", photo_proof = :photo";
            $params[':photo'] = $photoProof;
        }

        if ($newStatus === 'completed' && ($order['payment_method'] ?? '') === 'cod' && ($order['payment_status'] ?? '') !== 'paid') {
            $nowStr = bloomora_now();
            $updateSql .= ", payment_status = 'paid', paid_amount = total_amount, payment_confirmed_at = COALESCE(payment_confirmed_at, :pcat)";
            $params[':pcat'] = $nowStr;
            $pdo->prepare("UPDATE payments SET status = 'paid', paid_at = COALESCE(paid_at, :now) WHERE order_id = :oid AND status IN ('pending','processing')")
                ->execute([':now' => $nowStr, ':oid' => $orderId]);
        }

        $updateSql .= " WHERE id = :id";
        $pdo->prepare($updateSql)->execute($params);

        // Nếu hủy đơn đã thanh toán: không tự hoàn tiền tự động mà gắn cờ cần đối soát / hoàn tiền
        if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled' && ($order['payment_status'] ?? '') === 'paid') {
            $pdo->prepare("UPDATE payments SET needs_reconciliation = 1, reconciliation_note = :n WHERE order_id = :oid AND status = 'paid'")
                ->execute([':n' => "Đơn đã thanh toán bị hủy bởi Admin #{$adminId} — chờ thực hiện quy trình hoàn tiền", ':oid' => $orderId]);
        } elseif ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
            $pdo->prepare("UPDATE payments SET status = 'cancelled' WHERE order_id = :oid AND status IN ('pending','processing')")
                ->execute([':oid' => $orderId]);
            $pdo->prepare("UPDATE orders SET payment_status = 'cancelled' WHERE id = :oid AND payment_status IN ('pending','processing')")
                ->execute([':oid' => $orderId]);
        }

        // Khi hủy đơn: hoàn kho tự động (sản phẩm / biến thể / thành phần combo liên kết) và hoàn trả voucher
        if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
            $itemsStmt = $pdo->prepare("SELECT product_id, variant_id, variant_name, quantity FROM order_items WHERE order_id = :oid");
            $itemsStmt->execute([':oid' => $orderId]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

            $invUpdate     = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + :q WHERE id = :pid");
            $varUpdate     = $pdo->prepare("UPDATE product_variants SET stock_quantity = stock_quantity + :q WHERE id = :vid");
            $invLog        = $pdo->prepare("INSERT INTO inventory_logs (product_id, variant_id, change_quantity, remaining_quantity, reason, order_id, user_id, note, created_at) VALUES (:pid, :vid, :chg, :rem, 'cancel_refund', :oid, :uid, :note, NOW())");
            $remSel        = $pdo->prepare("SELECT stock_quantity FROM products WHERE id = :pid");
            $varRemSel     = $pdo->prepare("SELECT stock_quantity FROM product_variants WHERE id = :vid");
            $statusUpd     = $pdo->prepare("UPDATE products SET stock_status = :st WHERE id = :pid");
            $parentSync    = $pdo->prepare("UPDATE products SET stock_quantity = :tot, stock_status = :st WHERE id = :pid");
            $varSumSel     = $pdo->prepare("SELECT COALESCE(SUM(stock_quantity), 0) FROM product_variants WHERE product_id = :pid AND status = 'active'");
            $comboCompSel  = $pdo->prepare("SELECT component_product_id, component_variant_id, component_name, quantity FROM product_combo_items WHERE combo_product_id = :pid AND component_product_id IS NOT NULL");

            $refundOne = function (int $pid, ?int $vid, int $qty, string $noteText) use ($invUpdate, $varUpdate, $invLog, $remSel, $varRemSel, $statusUpd, $parentSync, $varSumSel, $orderId, $adminId) {
                $statusCalc = fn(int $rem): string => $rem <= 0 ? 'out_of_stock' : ($rem <= 5 ? 'low_stock' : 'in_stock');
                if ($vid && $vid > 0) {
                    $varUpdate->execute([':q' => $qty, ':vid' => $vid]);
                    $varRemSel->execute([':vid' => $vid]);
                    $rem = (int)$varRemSel->fetchColumn();
                    $varSumSel->execute([':pid' => $pid]);
                    $tot = (int)$varSumSel->fetchColumn();
                    $parentSync->execute([':tot' => $tot, ':st' => $statusCalc($tot), ':pid' => $pid]);
                } else {
                    $invUpdate->execute([':q' => $qty, ':pid' => $pid]);
                    $remSel->execute([':pid' => $pid]);
                    $rem = (int)$remSel->fetchColumn();
                    $statusUpd->execute([':st' => $statusCalc($rem), ':pid' => $pid]);
                }
                try {
                    $invLog->execute([
                        ':pid'  => $pid,
                        ':vid'  => ($vid && $vid > 0) ? $vid : null,
                        ':chg'  => $qty,
                        ':rem'  => $rem,
                        ':oid'  => $orderId,
                        ':uid'  => $adminId,
                        ':note' => $noteText,
                    ]);
                } catch (Throwable $ignore) {}
            };

            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $vid = !empty($it['variant_id']) ? (int)$it['variant_id'] : null;
                $qty = (int)$it['quantity'];
                $vLabel = !empty($it['variant_name']) ? ' [' . $it['variant_name'] . ']' : '';
                $refundOne($pid, $vid, $qty, 'Hoàn kho do hủy đơn ' . $order['order_code'] . $vLabel);

                $comboCompSel->execute([':pid' => $pid]);
                foreach ($comboCompSel->fetchAll(PDO::FETCH_ASSOC) as $pci) {
                    $compPid = (int)$pci['component_product_id'];
                    if ($compPid <= 0 || $compPid === $pid) continue;
                    $compVid = !empty($pci['component_variant_id']) ? (int)$pci['component_variant_id'] : null;
                    $compQty = max(1, (int)ceil((float)$pci['quantity'] * $qty));
                    $refundOne($compPid, $compVid, $compQty, 'Hoàn kho thành phần combo (' . $pci['component_name'] . ') do hủy đơn ' . $order['order_code']);
                }
            }

            // Hoàn lại voucher nếu đã áp dụng
            try {
                if (class_exists('PromotionService')) {
                    PromotionService::refundVoucherForOrder($pdo, $orderId);
                }
            } catch (Throwable $ignore) {}
        }

        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, :st, :note, :uid)")
            ->execute([':oid' => $orderId, ':st' => $newStatus, ':note' => $note, ':uid' => $adminId]);

        log_activity($adminId, 'update_order_status', 'orders', $orderId, "Cập nhật đơn #{$order['order_code']}: $oldStatus -> $newStatus. Ghi chú: $note");

        $pdo->commit();
        json_response(['success' => true, 'message' => 'Cập nhật trạng thái đơn hàng thành công.']);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $orderId = (int)($_GET['id'] ?? 0);
        $adminId = (int)$_SESSION['user_id'];
        if ($orderId <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID đơn hàng cần xóa.'], 400);
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT id, order_code, order_status, payment_status FROM orders WHERE id = :id FOR UPDATE");
        $st->execute([':id' => $orderId]);
        $order = $st->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Không tìm thấy đơn hàng.'], 404);
        }
        if ($order['order_status'] !== 'cancelled') {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Chỉ được xóa vĩnh viễn đơn hàng đã ở trạng thái Đã hủy (Cancelled).'], 409);
        }
        if (in_array($order['payment_status'], ['paid', 'partially_refunded'], true)) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Không thể xóa đơn hàng đã phát sinh thu tiền trực tuyến để bảo toàn sổ kế toán.'], 409);
        }

        $pdo->prepare("DELETE FROM orders WHERE id = :id")->execute([':id' => $orderId]);
        log_activity($adminId, 'delete_order', 'orders', $orderId, "Xóa đơn hàng đã hủy #{$order['order_code']}");
        $pdo->commit();
        json_response(['success' => true, 'message' => 'Đã xóa đơn hàng #' . $order['order_code'] . ' thành công.']);
    }

    json_response(['success' => false, 'message' => 'Phương thức HTTP không được hỗ trợ.'], 405);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Admin Orders Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi xử lý đơn hàng quản trị.'], 500);
}
