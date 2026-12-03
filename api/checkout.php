<?php
declare(strict_types=1);

/**
 * POST /api/checkout.php - Xử lý đặt hàng Bloomora Florist
 * Chuẩn ACID Transaction, Server-side Pricing, Stock Deduction & Multi-Payment Support
 */

require_once __DIR__ . '/../core/bootstrap.php';

init_secure_session();
api_only_method('POST');

try {
    $pdo = getDBConnection();
    $input = get_json_input();

    // 1. Thu thập và chuẩn hóa dữ liệu từ Frontend
    $senderName    = sanitize_string($input['senderName'] ?? 'Khách hàng', 100);
    $senderPhone   = sanitize_string($input['senderPhone'] ?? '', 20);
    $isAnonymous   = !empty($input['isAnonymous']) ? 1 : 0;
    $receiverName  = sanitize_string($input['receiverName'] ?? '', 100);
    $receiverPhone = sanitize_string($input['receiverPhone'] ?? '', 20);
    $address       = sanitize_string($input['address'] ?? '', 255);
    $city          = sanitize_string($input['city'] ?? 'TP. Hồ Chí Minh', 50);
    $deliveryDate  = sanitize_string($input['deliveryDate'] ?? date('Y-m-d'), 20);
    $deliveryTime  = sanitize_string($input['deliveryTime'] ?? 'Hỏa tốc 60-90 phút', 50);
    $bannerMessage = sanitize_string($input['bannerMessage'] ?? '', 500);
    
    // Hỗ trợ đầy đủ phương thức: vietqr, bank_transfer, vnpay, momo, cod
    $rawPaymentMethod = strtolower(trim((string)($input['paymentMethod'] ?? 'vietqr')));
    $validPaymentMethods = ['vietqr', 'momo', 'vnpay', 'cod', 'bank_transfer'];
    $paymentMethod = in_array($rawPaymentMethod, $validPaymentMethods, true) ? $rawPaymentMethod : 'vietqr';

    if ($deliveryDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $deliveryDate)) {
        $todayVn = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
        if ($deliveryDate < $todayVn) {
            json_response(['success' => false, 'message' => 'Ngày giao hoa không thể nằm trong quá khứ. Vui lòng chọn từ hôm nay trở đi.'], 400);
        }
    }

    $voucherCode   = sanitize_string($input['voucherCode'] ?? ($input['code'] ?? ''), 50);
    $items         = (isset($input['items']) && is_array($input['items'])) ? $input['items'] : [];
    $userId        = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    // 2. Validate dữ liệu người nhận và giỏ hàng
    if ($receiverName === '' || $receiverPhone === '' || $address === '') {
        json_response(['success' => false, 'message' => 'Vui lòng cung cấp đầy đủ tên, số điện thoại và địa chỉ người nhận.'], 400);
    }

    if (empty($items)) {
        json_response(['success' => false, 'message' => 'Giỏ hàng của bạn đang trống.'], 400);
    }

    // Giá niêm yết phụ kiện tặng kèm (server-side pricing)
    $addonPrices = [
        'gau-bong' => ['name' => 'Gấu Bông Teddy Cao Cấp', 'price' => 80000],
        'socola'   => ['name' => 'Hộp Socola Ferrero Rocher', 'price' => 120000],
        'nen-thom' => ['name' => 'Nến Thơm Tinh Dầu Tự Nhiên', 'price' => 150000],
        'banh-kem' => ['name' => 'Bánh Kem Mini Chúc Mừng', 'price' => 180000],
    ];

    // Đồng bộ trạng thái khuyến mãi theo giờ VN trước khi mở transaction khóa dòng
    if ($voucherCode !== '' && class_exists('PromotionService')) {
        PromotionService::syncStatuses($pdo);
    }

    // 3. Khởi tạo Database Transaction
    $pdo->beginTransaction();

    // Query khóa hàng FOR UPDATE để chống race-condition / bán vượt tồn kho
    // Lưu ý: Không SELECT cost_price hay internal_note
    $productStmt = $pdo->prepare("SELECT id, name, sku, price, sale_price, stock_quantity, reserved_quantity, stock_status, has_variants, thumbnail
                                  FROM products 
                                  WHERE (id = :id OR sku = :sku) AND is_active = 1 
                                  LIMIT 1 FOR UPDATE");

    $variantStmt = $pdo->prepare("SELECT id, product_id, sku, variant_name, price, stock_quantity, reserved_quantity, status
                                  FROM product_variants
                                  WHERE id = :vid AND product_id = :pid
                                  LIMIT 1 FOR UPDATE");

    $activeVarCountStmt = $pdo->prepare("SELECT id, status FROM product_variants WHERE product_id = :pid AND status = 'active' ORDER BY sort_order ASC, id ASC FOR UPDATE");

    $comboCompStmt = $pdo->prepare("SELECT id, component_product_id, component_variant_id, component_name, quantity
                                    FROM product_combo_items
                                    WHERE combo_product_id = :pid AND component_product_id IS NOT NULL
                                    ORDER BY component_product_id ASC, COALESCE(component_variant_id, 0) ASC");

    $updateStockStmt = $pdo->prepare("UPDATE products 
                                      SET stock_quantity = :stock_after,
                                          stock_status = :stock_status
                                      WHERE id = :id");

    $updateVariantStockStmt = $pdo->prepare("UPDATE product_variants SET stock_quantity = :stock_after WHERE id = :vid");

    // Kiểm tra an toàn bảng inventory_logs trước khi chuẩn bị câu lệnh
    $hasInventoryLogs = (bool)$pdo->query("SHOW TABLES LIKE 'inventory_logs'")->fetch();
    $logStmt = null;
    if ($hasInventoryLogs) {
        $logStmt = $pdo->prepare("INSERT INTO inventory_logs (product_id, variant_id, change_quantity, remaining_quantity, reason, order_id, user_id, note, created_at)
                                  VALUES (:pid, :vid, :chg, :rem, 'sale', :oid, :uid, :note, NOW())");
    }

    $subtotal = 0.0;
    $orderItemsData = [];
    $prodPhysicalMap = [];
    $prodAvailableMap = [];
    $varPhysicalMap = [];
    $varAvailableMap = [];
    $comboDeductions = [];
    $parentsToResync = [];

    // 4. Kiểm tra từng sản phẩm/biến thể/thành phần combo và tính giá thực tế trên server
    foreach ($items as $item) {
        $itemId = $item['id'] ?? ($item['productId'] ?? null);
        $reqVariantId = isset($item['variantId']) ? (int)$item['variantId'] : (isset($item['variant_id']) ? (int)$item['variant_id'] : 0);
        $qty = max(1, (int)($item['quantity'] ?? 1));
        if ($itemId === null || $itemId === '') continue;

        $productStmt->execute([':id' => $itemId, ':sku' => (string)$itemId]);
        $prod = $productStmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => "Sản phẩm ID #{$itemId} không tồn tại hoặc đã ngừng bán."], 400);
        }

        $pid = (int)$prod['id'];
        if (!isset($prodPhysicalMap[$pid])) {
            $prodPhysicalMap[$pid] = (int)$prod['stock_quantity'];
            $prodAvailableMap[$pid] = max(0, (int)$prod['stock_quantity'] - (int)($prod['reserved_quantity'] ?? 0));
        }

        // Xử lý biến thể nếu sản phẩm có biến thể hoặc client gửi variantId
        $chosenVar = null;
        if ($reqVariantId > 0) {
            $variantStmt->execute([':vid' => $reqVariantId, ':pid' => $pid]);
            $chosenVar = $variantStmt->fetch(PDO::FETCH_ASSOC);
            if (!$chosenVar || $chosenVar['status'] !== 'active') {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => "Phiên bản sản phẩm được chọn cho '{$prod['name']}' không tồn tại hoặc đã ngừng bán."], 400);
            }
        } else {
            $activeVarCountStmt->execute([':pid' => $pid]);
            $activeVars = $activeVarCountStmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($activeVars) === 1) {
                $variantStmt->execute([':vid' => (int)$activeVars[0]['id'], ':pid' => $pid]);
                $chosenVar = $variantStmt->fetch(PDO::FETCH_ASSOC);
            } elseif (count($activeVars) > 1) {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => "Vui lòng chọn phiên bản / kích thước cụ thể cho sản phẩm '{$prod['name']}'."], 400);
            }
        }

        $unitPrice = (float)$prod['price'];
        $chosenVarId = null;
        $chosenVarName = null;
        $chosenVarSku = null;
        $itemStockAfter = 0;

        if ($chosenVar) {
            $vid = (int)$chosenVar['id'];
            if (!isset($varPhysicalMap[$vid])) {
                $varPhysicalMap[$vid] = (int)$chosenVar['stock_quantity'];
                $varAvailableMap[$vid] = max(0, (int)$chosenVar['stock_quantity'] - (int)($chosenVar['reserved_quantity'] ?? 0));
            }
            $avail = $varAvailableMap[$vid];
            if ($avail < $qty) {
                $pdo->rollBack();
                $msg = ($avail === 0)
                    ? "Phiên bản '{$chosenVar['variant_name']}' của '{$prod['name']}' hiện đã hết hàng."
                    : "Phiên bản '{$chosenVar['variant_name']}' của '{$prod['name']}' chỉ còn {$avail} sản phẩm trong kho (bạn đặt {$qty}).";
                json_response(['success' => false, 'message' => $msg], 400);
            }
            $varAvailableMap[$vid] -= $qty;
            $varPhysicalMap[$vid] = max(0, $varPhysicalMap[$vid] - $qty);
            $itemStockAfter = $varPhysicalMap[$vid];
            $parentsToResync[$pid] = true;

            $unitPrice = (float)$chosenVar['price'];
            $chosenVarId = $vid;
            $chosenVarName = (string)$chosenVar['variant_name'];
            $chosenVarSku = (string)($chosenVar['sku'] ?: $prod['sku']);
        } else {
            $avail = $prodAvailableMap[$pid];
            if ($avail < $qty || $prod['stock_status'] === 'out_of_stock') {
                $pdo->rollBack();
                $msg = ($avail === 0)
                    ? "Sản phẩm '{$prod['name']}' hiện đã hết hàng."
                    : "Sản phẩm '{$prod['name']}' chỉ còn {$avail} sản phẩm trong kho (bạn đặt {$qty}).";
                json_response(['success' => false, 'message' => $msg], 400);
            }
            $prodAvailableMap[$pid] -= $qty;
            $prodPhysicalMap[$pid] = max(0, $prodPhysicalMap[$pid] - $qty);
            $itemStockAfter = $prodPhysicalMap[$pid];
        }

        // Kiểm tra tồn kho các thành phần liên kết nếu là Combo liên kết kho thực tế
        $comboCompStmt->execute([':pid' => $pid]);
        foreach ($comboCompStmt->fetchAll(PDO::FETCH_ASSOC) as $pci) {
            $compPid = (int)$pci['component_product_id'];
            $compVid = !empty($pci['component_variant_id']) ? (int)$pci['component_variant_id'] : 0;
            if ($compPid <= 0 || $compPid === $pid) continue;

            $reqCompQty = max(1, (int)ceil(((float)$pci['quantity']) * $qty));
            $productStmt->execute([':id' => $compPid, ':sku' => (string)$compPid]);
            $compProd = $productStmt->fetch(PDO::FETCH_ASSOC);
            if (!$compProd) {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => "Thành phần combo '{$pci['component_name']}' hiện không còn bán."], 400);
            }
            if (!isset($prodPhysicalMap[$compPid])) {
                $prodPhysicalMap[$compPid] = (int)$compProd['stock_quantity'];
                $prodAvailableMap[$compPid] = max(0, (int)$compProd['stock_quantity'] - (int)($compProd['reserved_quantity'] ?? 0));
            }

            if ($compVid > 0) {
                $variantStmt->execute([':vid' => $compVid, ':pid' => $compPid]);
                $compVar = $variantStmt->fetch(PDO::FETCH_ASSOC);
                if (!$compVar || $compVar['status'] !== 'active') {
                    $pdo->rollBack();
                    json_response(['success' => false, 'message' => "Biến thể thành phần combo '{$pci['component_name']}' hiện ngừng bán."], 400);
                }
                if (!isset($varPhysicalMap[$compVid])) {
                    $varPhysicalMap[$compVid] = (int)$compVar['stock_quantity'];
                    $varAvailableMap[$compVid] = max(0, (int)$compVar['stock_quantity'] - (int)($compVar['reserved_quantity'] ?? 0));
                }
                if ($varAvailableMap[$compVid] < $reqCompQty) {
                    $pdo->rollBack();
                    json_response(['success' => false, 'message' => "Thành phần combo '{$pci['component_name']}' chỉ còn {$varAvailableMap[$compVid]} sản phẩm trong kho."], 400);
                }
                $varAvailableMap[$compVid] -= $reqCompQty;
                $varPhysicalMap[$compVid] = max(0, $varPhysicalMap[$compVid] - $reqCompQty);
                $parentsToResync[$compPid] = true;
                $comboDeductions[] = ['product_id' => $compPid, 'variant_id' => $compVid, 'qty' => $reqCompQty, 'stock_after' => $varPhysicalMap[$compVid], 'name' => $pci['component_name']];
            } else {
                if ($prodAvailableMap[$compPid] < $reqCompQty || $compProd['stock_status'] === 'out_of_stock') {
                    $pdo->rollBack();
                    json_response(['success' => false, 'message' => "Thành phần combo '{$pci['component_name']}' chỉ còn {$prodAvailableMap[$compPid]} sản phẩm trong kho."], 400);
                }
                $prodAvailableMap[$compPid] -= $reqCompQty;
                $prodPhysicalMap[$compPid] = max(0, $prodPhysicalMap[$compPid] - $reqCompQty);
                $comboDeductions[] = ['product_id' => $compPid, 'variant_id' => null, 'qty' => $reqCompQty, 'stock_after' => $prodPhysicalMap[$compPid], 'name' => $pci['component_name']];
            }
        }

        $addonsExtra = 0.0;
        $addonNames = [];
        $addonsSnapshot = [];

        if (!empty($item['addons']) && is_array($item['addons'])) {
            foreach ($item['addons'] as $add) {
                $aid = is_array($add) ? ($add['id'] ?? '') : (string)$add;
                if (isset($addonPrices[$aid])) {
                    $addonsExtra += (float)$addonPrices[$aid]['price'];
                    $addonNames[] = $addonPrices[$aid]['name'];
                    $addonsSnapshot[] = [
                        'id'    => $aid,
                        'name'  => $addonPrices[$aid]['name'],
                        'price' => (float)$addonPrices[$aid]['price'],
                    ];
                }
            }
        }

        $custIn = (isset($item['customization']) && is_array($item['customization'])) ? $item['customization'] : [];
        $ribbonMsg = sanitize_string($custIn['ribbonText'] ?? ($custIn['cardMessage'] ?? ($item['ribbonText'] ?? '')), 500);
        $packNote  = sanitize_string($custIn['packNote'] ?? ($item['packNote'] ?? ''), 300);
        $custSnapshot = [];
        if ($ribbonMsg !== '') $custSnapshot['ribbonText'] = $ribbonMsg;
        if ($packNote !== '')  $custSnapshot['packNote'] = $packNote;
        if (!empty($addonsSnapshot)) $custSnapshot['addons'] = $addonsSnapshot;
        $customizationJson = !empty($custSnapshot) ? json_encode($custSnapshot, JSON_UNESCAPED_UNICODE) : null;

        $lineUnit = $unitPrice + $addonsExtra;
        $lineTotal = $lineUnit * $qty;
        $subtotal += $lineTotal;

        $displayName = $prod['name'] . (!empty($addonNames) ? ' (Kèm: ' . implode(', ', $addonNames) . ')' : '');

        $orderItemsData[] = [
            'product_id'         => $pid,
            'variant_id'         => $chosenVarId,
            'product_name'       => $displayName,
            'variant_name'       => $chosenVarName,
            'variant_sku'        => $chosenVarSku,
            'product_sku'        => (string)$prod['sku'],
            'unit_price'         => $lineUnit,
            'quantity'           => $qty,
            'total_price'        => $lineTotal,
            'stock_after'        => $itemStockAfter,
            'customization_json' => $customizationJson,
        ];
    }

    if (empty($orderItemsData)) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Không có sản phẩm hợp lệ trong giỏ hàng.'], 400);
    }

    // 5. Xử lý Voucher / Mã khuyến mãi (Strict Server-side Validation + Row Lock FOR UPDATE)
    $discountAmount = 0.0;
    $appliedVoucher = null;
    $voucherSnapshotJson = null;
    $customerPhoneForVoucher = $senderPhone !== '' ? $senderPhone : $receiverPhone;

    if ($voucherCode !== '' && class_exists('PromotionService')) {
        $res = PromotionService::checkVoucher(
            $pdo,
            $voucherCode,
            $subtotal,
            $userId,
            $items,
            $customerPhoneForVoucher,
            true // Khóa dòng FOR UPDATE trong transaction DB đang mở
        );
        if (empty($res['valid'])) {
            $pdo->rollBack();
            json_response([
                'success' => false,
                'message' => $res['message'] ?? 'Mã khuyến mãi không hợp lệ hoặc đã hết hiệu lực.'
            ], 400);
        }
        $appliedVoucher = $res['voucher'];
        $discountAmount = (float)($res['discountAmount'] ?? 0.0);
        $voucherSnapshotJson = json_encode([
            'voucher_id'      => (int)$appliedVoucher['id'],
            'code'            => (string)$appliedVoucher['code'],
            'program_name'    => (string)($appliedVoucher['program_name'] ?? $appliedVoucher['code']),
            'discount_type'   => (string)$appliedVoucher['discount_type'],
            'discount_value'  => (float)$appliedVoucher['discount_value'],
            'discount_amount' => $discountAmount,
            'scope_type'      => (string)($appliedVoucher['scope_type'] ?? 'all'),
        ], JSON_UNESCAPED_UNICODE);
    }

    $discountAmount = round(min($discountAmount, $subtotal), 2);
    $shippingFee = 0.00; // Miễn phí giao hoa toàn quốc theo chính sách Bloomora
    $totalAmount = max(0.0, round($subtotal - $discountAmount + $shippingFee, 2));

    // 6. Tạo mã đơn hàng duy nhất dạng BLxxxxx
    $orderCode = '';
    for ($i = 0; $i < 10; $i++) {
        $candidate = 'BL' . random_int(10000, 99999);
        $chk = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE order_code = :c');
        $chk->execute([':c' => $candidate]);
        if ((int)$chk->fetchColumn() === 0) {
            $orderCode = $candidate;
            break;
        }
    }
    if ($orderCode === '') {
        $orderCode = 'BL' . date('ymdHis');
    }

    // 7. Tạo bản ghi đơn hàng trong bảng `orders`
    // Tách bạch trạng thái thanh toán và trạng thái đơn hàng:
    // - COD: order_status = 'received', payment_status = 'unpaid' (KHÔNG tự động paid)
    // - Online (VietQR / VNPay / MoMo / Bank): order_status = 'pending_payment', payment_status = 'pending'
    $initialOrderStatus = ($paymentMethod === 'cod') ? 'received' : 'pending_payment';
    $initialPaymentStatus = ($paymentMethod === 'cod') ? 'unpaid' : 'pending';

    $hasVoucherCol = (bool)$pdo->query("SHOW COLUMNS FROM orders LIKE 'voucher_code'")->fetch();
    $hasVoucherIdCol = (bool)$pdo->query("SHOW COLUMNS FROM orders LIKE 'voucher_id'")->fetch();
    if ($hasVoucherCol && $hasVoucherIdCol) {
        $orderSql = "INSERT INTO orders (
            order_code, user_id, sender_name, sender_phone, is_anonymous,
            receiver_name, receiver_phone, receiver_address, city,
            delivery_date, delivery_time_slot, card_message, ribbon_message,
            voucher_code, voucher_id, voucher_snapshot, subtotal, shipping_fee, discount_amount, total_amount,
            payment_method, payment_status, order_status
        ) VALUES (
            :order_code, :user_id, :sender_name, :sender_phone, :is_anonymous,
            :receiver_name, :receiver_phone, :receiver_address, :city,
            :delivery_date, :delivery_time_slot, :card_message, :ribbon_message,
            :voucher_code, :voucher_id, :voucher_snapshot, :subtotal, :shipping_fee, :discount_amount, :total_amount,
            :payment_method, :pay_status, :ord_status
        )";
    } elseif ($hasVoucherCol) {
        $orderSql = "INSERT INTO orders (
            order_code, user_id, sender_name, sender_phone, is_anonymous,
            receiver_name, receiver_phone, receiver_address, city,
            delivery_date, delivery_time_slot, card_message, ribbon_message,
            voucher_code, subtotal, shipping_fee, discount_amount, total_amount,
            payment_method, payment_status, order_status
        ) VALUES (
            :order_code, :user_id, :sender_name, :sender_phone, :is_anonymous,
            :receiver_name, :receiver_phone, :receiver_address, :city,
            :delivery_date, :delivery_time_slot, :card_message, :ribbon_message,
            :voucher_code, :subtotal, :shipping_fee, :discount_amount, :total_amount,
            :payment_method, :pay_status, :ord_status
        )";
    } else {
        $orderSql = "INSERT INTO orders (
            order_code, user_id, sender_name, sender_phone, is_anonymous,
            receiver_name, receiver_phone, receiver_address, city,
            delivery_date, delivery_time_slot, card_message, ribbon_message,
            subtotal, shipping_fee, discount_amount, total_amount,
            payment_method, payment_status, order_status
        ) VALUES (
            :order_code, :user_id, :sender_name, :sender_phone, :is_anonymous,
            :receiver_name, :receiver_phone, :receiver_address, :city,
            :delivery_date, :delivery_time_slot, :card_message, :ribbon_message,
            :subtotal, :shipping_fee, :discount_amount, :total_amount,
            :payment_method, :pay_status, :ord_status
        )";
    }

    $params = [
        ':order_code'          => $orderCode,
        ':user_id'             => $userId,
        ':sender_name'         => $senderName,
        ':sender_phone'        => $senderPhone,
        ':is_anonymous'        => $isAnonymous,
        ':receiver_name'       => $receiverName,
        ':receiver_phone'      => $receiverPhone,
        ':receiver_address'    => $address,
        ':city'                => $city,
        ':delivery_date'       => $deliveryDate,
        ':delivery_time_slot'  => $deliveryTime,
        ':card_message'        => $bannerMessage,
        ':ribbon_message'      => $bannerMessage,
        ':subtotal'            => $subtotal,
        ':shipping_fee'        => $shippingFee,
        ':discount_amount'     => $discountAmount,
        ':total_amount'        => $totalAmount,
        ':payment_method'      => $paymentMethod,
        ':pay_status'          => $initialPaymentStatus,
        ':ord_status'          => $initialOrderStatus,
    ];
    if ($hasVoucherCol) {
        $params[':voucher_code'] = ($appliedVoucher ? $appliedVoucher['code'] : null);
    }
    if ($hasVoucherCol && $hasVoucherIdCol) {
        $params[':voucher_id'] = ($appliedVoucher ? (int)$appliedVoucher['id'] : null);
        $params[':voucher_snapshot'] = $voucherSnapshotJson;
    }

    $pdo->prepare($orderSql)->execute($params);
    $orderId = (int)$pdo->lastInsertId();

    // 7b. Ghi nhận sử dụng voucher & trừ lượt sử dụng nguyên tử (ACID)
    if ($appliedVoucher !== null && class_exists('PromotionService')) {
        PromotionService::redeemVoucher(
            $pdo,
            $appliedVoucher,
            $orderId,
            $orderCode,
            $discountAmount,
            $userId,
            $customerPhoneForVoucher
        );
    }

    // 8. Tạo chi tiết đơn hàng trong `order_items` và trừ tồn kho sản phẩm / biến thể / thành phần combo
    $itemInsert = $pdo->prepare("INSERT INTO order_items (
        order_id, product_id, variant_id, product_name, variant_name, variant_sku, product_sku, unit_price, quantity, total_price, customization_json
    ) VALUES (
        :order_id, :product_id, :variant_id, :product_name, :variant_name, :variant_sku, :product_sku, :unit_price, :quantity, :total_price, :customization_json
    )");

    foreach ($orderItemsData as $it) {
        $itemInsert->execute([
            ':order_id'           => $orderId,
            ':product_id'         => $it['product_id'],
            ':variant_id'         => $it['variant_id'],
            ':product_name'       => $it['product_name'],
            ':variant_name'       => $it['variant_name'],
            ':variant_sku'        => $it['variant_sku'],
            ':product_sku'        => $it['product_sku'],
            ':unit_price'         => $it['unit_price'],
            ':quantity'           => $it['quantity'],
            ':total_price'        => $it['total_price'],
            ':customization_json' => $it['customization_json'],
        ]);

        if (!empty($it['variant_id'])) {
            $updateVariantStockStmt->execute([
                ':stock_after' => $it['stock_after'],
                ':vid'         => (int)$it['variant_id'],
            ]);
        } else {
            $newStockStatus = ($it['stock_after'] <= 0) ? 'out_of_stock' : (($it['stock_after'] <= 5) ? 'low_stock' : 'in_stock');
            $updateStockStmt->execute([
                ':stock_after'  => $it['stock_after'],
                ':stock_status' => $newStockStatus,
                ':id'           => $it['product_id'],
            ]);
        }

        if ($logStmt !== null) {
            try {
                $logStmt->execute([
                    ':pid'  => $it['product_id'],
                    ':vid'  => $it['variant_id'],
                    ':chg'  => -$it['quantity'],
                    ':rem'  => $it['stock_after'],
                    ':oid'  => $orderId,
                    ':uid'  => $userId,
                    ':note' => 'Bán hàng đơn ' . $orderCode . (!empty($it['variant_name']) ? ' [' . $it['variant_name'] . ']' : ''),
                ]);
            } catch (Throwable $ignore) {}
        }
    }

    // Trừ kho các thành phần liên kết của Combo (nếu có)
    foreach ($comboDeductions as $cd) {
        if (!empty($cd['variant_id'])) {
            $updateVariantStockStmt->execute([':stock_after' => $cd['stock_after'], ':vid' => (int)$cd['variant_id']]);
        } else {
            $stStatus = ($cd['stock_after'] <= 0) ? 'out_of_stock' : (($cd['stock_after'] <= 5) ? 'low_stock' : 'in_stock');
            $updateStockStmt->execute([':stock_after' => $cd['stock_after'], ':stock_status' => $stStatus, ':id' => $cd['product_id']]);
        }
        if ($logStmt !== null) {
            try {
                $logStmt->execute([
                    ':pid'  => $cd['product_id'],
                    ':vid'  => $cd['variant_id'],
                    ':chg'  => -$cd['qty'],
                    ':rem'  => $cd['stock_after'],
                    ':oid'  => $orderId,
                    ':uid'  => $userId,
                    ':note' => 'Xuất thành phần combo (' . $cd['name'] . ') đơn ' . $orderCode,
                ]);
            } catch (Throwable $ignore) {}
        }
    }

    // Đồng bộ lại tổng tồn kho bảng products đối với sản phẩm có biến thể vừa trừ kho
    if (!empty($parentsToResync)) {
        $sumVarStmt = $pdo->prepare("SELECT COALESCE(SUM(stock_quantity), 0) FROM product_variants WHERE product_id = :pid AND status = 'active'");
        foreach (array_keys($parentsToResync) as $syncPid) {
            $sumVarStmt->execute([':pid' => (int)$syncPid]);
            $totalVarStock = (int)$sumVarStmt->fetchColumn();
            $pStatus = ($totalVarStock <= 0) ? 'out_of_stock' : (($totalVarStock <= 5) ? 'low_stock' : 'in_stock');
            $updateStockStmt->execute([':stock_after' => $totalVarStock, ':stock_status' => $pStatus, ':id' => (int)$syncPid]);
        }
    }

    // 9. Cập nhật lịch sử trạng thái đơn hoa trong `order_status_history`
    $hasHistoryTable = (bool)$pdo->query("SHOW TABLES LIKE 'order_status_history'")->fetch();
    if ($hasHistoryTable) {
        $initNote = ($paymentMethod === 'cod')
            ? 'Hệ thống đã tiếp nhận đơn hàng COD'
            : 'Đã tạo đơn hàng, chờ khách hàng thanh toán trực tuyến';
        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, :st, :note, :uid)")
            ->execute([':oid' => $orderId, ':st' => $initialOrderStatus, ':note' => $initNote, ':uid' => $userId]);
    }

    // 9b. Tạo bản ghi phiên thanh toán trong `payments` & khởi tạo URL / QR qua Gateway Provider
    $paymentInfo = PaymentService::createPaymentForOrder($pdo, [
        'id'             => $orderId,
        'order_code'     => $orderCode,
        'payment_method' => $paymentMethod,
        'total_amount'   => $totalAmount,
    ], 1);

    // 10. Hoàn tất Transaction
    $pdo->commit();

    // 11. Lấy URL QR (từ BankTransferProvider hoặc fallback chuẩn)
    $vietqrUrl = $paymentInfo['qr_image_url']
        ?: ("https://img.vietqr.io/image/MB-0988123456-compact2.png?amount=" . (int)round($totalAmount) . "&addInfo=" . rawurlencode($paymentInfo['transaction_reference'] ?? $orderCode) . "&accountName=BLOOMORA%20FLORIST");

    json_response([
        'success' => true,
        'message' => 'Đặt hoa thành công!',
        'data'    => [
            'orderId'        => $orderId,
            'orderCode'      => $orderCode,
            'voucherCode'    => $appliedVoucher ? $appliedVoucher['code'] : null,
            'subtotal'       => $subtotal,
            'discountAmount' => $discountAmount,
            'shippingFee'    => $shippingFee,
            'totalAmount'    => $totalAmount,
            'paymentMethod'  => $paymentMethod,
            'paymentStatus'  => $initialPaymentStatus,
            'orderStatus'    => $initialOrderStatus,
            'vietqrUrl'      => $vietqrUrl,
            'payment'        => $paymentInfo,
            'senderName'     => $isAnonymous ? 'Người tặng ẩn danh' : $senderName,
            'senderPhone'    => $senderPhone,
            'receiverName'   => $receiverName,
            'receiverPhone'  => $receiverPhone,
            'address'        => $address,
            'city'           => $city,
            'deliveryDate'   => $deliveryDate,
            'deliveryTime'   => $deliveryTime,
            'bannerMessage'  => $bannerMessage
        ]
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Checkout Error] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_response([
        'success' => false,
        'message' => 'Không thể hoàn tất đơn hàng. Vui lòng thử lại sau.'
    ], 500);
}
