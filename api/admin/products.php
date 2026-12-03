<?php
declare(strict_types=1);

/**
 * API QUẢN LÝ SẢN PHẨM ADMIN (Đa loại SP, Thuộc tính động, Biến thể, Hình ảnh & Combo)
 * GET    /api/admin/products.php                               - Danh sách kèm bộ lọc & phân trang
 * GET    /api/admin/products.php?id=X                          - Chi tiết đầy đủ sản phẩm (Admin)
 * GET    /api/admin/products.php?preview_type_change=1&id=X&new_type_id=Y
 * POST   /api/admin/products.php                               - Tạo sản phẩm + thuộc tính động + biến thể + ảnh + combo
 * PUT    /api/admin/products.php?id=X                          - Cập nhật sản phẩm + cảnh báo đổi loại SP
 * DELETE /api/admin/products.php?id=X                          - Lưu trữ an toàn hoặc xóa nếu chưa dùng
 */
require_once __DIR__ . '/../../core/bootstrap.php';

require_admin_auth();

if (!function_exists('bloomora_slugify')) {
    function bloomora_slugify(string $text): string
    {
        return ProductService::slugify($text);
    }
}

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $adminId = (int)($_SESSION['user_id'] ?? 0);

    // =========================================================================
    // GET: Xem trước đổi loại SP, Chi tiết 1 sản phẩm hoặc Danh sách có lọc
    // =========================================================================
    if ($method === 'GET') {
        if (($_GET['preview_type_change'] ?? '0') === '1') {
            $pid = (int)($_GET['id'] ?? 0);
            $newTypeId = (int)($_GET['new_type_id'] ?? 0);
            if ($pid <= 0 || $newTypeId <= 0) {
                json_response(['success' => false, 'message' => 'Thiếu id hoặc new_type_id.'], 400);
            }
            $preview = ProductService::previewTypeChange($pdo, $pid, $newTypeId);
            json_response(['success' => true, 'data' => $preview]);
        }

        $detailId = (int)($_GET['id'] ?? 0);
        if ($detailId > 0) {
            $stmt = $pdo->prepare("
                SELECT p.*, c.name AS categoryName, c.slug AS categorySlug
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $detailId]);
            $prod = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$prod) {
                json_response(['success' => false, 'message' => 'Sản phẩm không tồn tại.'], 404);
            }

            $arr = [$prod];
            ProductService::hydrateProducts($pdo, $arr, true);
            $full = $arr[0];

            $ordCnt = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE product_id = :pid");
            $ordCnt->execute([':pid' => $detailId]);
            $full['order_count'] = (int)$ordCnt->fetchColumn();

            $logStmt = $pdo->prepare("
                SELECT il.*, u.full_name AS user_name
                FROM inventory_logs il
                LEFT JOIN users u ON u.id = il.user_id
                WHERE il.product_id = :pid
                ORDER BY il.id DESC
                LIMIT 15
            ");
            $logStmt->execute([':pid' => $detailId]);
            $full['inventory_logs'] = $logStmt->fetchAll(PDO::FETCH_ASSOC);

            json_response(['success' => true, 'data' => $full]);
        }

        // Danh sách sản phẩm kèm bộ lọc & phân trang
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = max(1, min(200, (int)($_GET['limit'] ?? 100)));
        $offset = ($page - 1) * $limit;
        $search = trim((string)($_GET['search'] ?? ''));
        $categoryId = (int)($_GET['category_id'] ?? 0);
        $productTypeId = (int)($_GET['product_type_id'] ?? 0);
        $status = trim((string)($_GET['status'] ?? ''));
        $stockStatus = trim((string)($_GET['stock_status'] ?? ''));
        $sort = trim((string)($_GET['sort'] ?? 'id_desc'));

        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = '(p.name LIKE :s1 OR p.sku LIKE :s2 OR p.primary_flower LIKE :s3 OR p.secondary_flower LIKE :s4 OR EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = p.id AND pv.sku LIKE :s5))';
            $kw = "%{$search}%";
            $params[':s1'] = $kw;
            $params[':s2'] = $kw;
            $params[':s3'] = $kw;
            $params[':s4'] = $kw;
            $params[':s5'] = $kw;
        }
        if ($categoryId > 0) {
            $where[] = 'p.category_id = :cid';
            $params[':cid'] = $categoryId;
        }
        if ($productTypeId > 0) {
            $where[] = 'p.product_type_id = :ptid';
            $params[':ptid'] = $productTypeId;
        }
        if ($status === 'active') {
            $where[] = 'p.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'p.is_active = 0';
        }

        if ($stockStatus === 'in_stock') {
            $where[] = 'p.stock_quantity > 5';
        } elseif ($stockStatus === 'low_stock') {
            $where[] = '(p.stock_quantity > 0 AND p.stock_quantity <= 5)';
        } elseif ($stockStatus === 'out_of_stock') {
            $where[] = 'p.stock_quantity = 0';
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $cst = $pdo->prepare("SELECT COUNT(*) FROM products p $whereSql");
        $cst->execute($params);
        $total = (int)$cst->fetchColumn();

        $orderBy = 'p.id DESC';
        if ($sort === 'id_asc') $orderBy = 'p.id ASC';
        elseif ($sort === 'price_asc') $orderBy = 'p.price ASC';
        elseif ($sort === 'price_desc') $orderBy = 'p.price DESC';
        elseif ($sort === 'stock_asc') $orderBy = 'p.stock_quantity ASC';
        elseif ($sort === 'stock_desc') $orderBy = 'p.stock_quantity DESC';
        elseif ($sort === 'name_asc') $orderBy = 'p.name ASC';
        elseif ($sort === 'rating_desc') $orderBy = 'p.rating DESC, p.reviews_count DESC';

        $sql = "SELECT p.*, c.name AS categoryName, pt.name AS product_type_name, pt.code AS product_type_code, pt.icon AS product_type_icon,
                       (SELECT COUNT(*) FROM product_variants pv WHERE pv.product_id = p.id) AS variant_count,
                       (SELECT COUNT(*) FROM product_images pi WHERE pi.product_id = p.id) AS image_count,
                       (SELECT COUNT(*) FROM product_combo_items pci WHERE pci.combo_product_id = p.id) AS combo_count,
                       CASE WHEN p.price > 0 THEN ROUND(((p.price - COALESCE(p.cost_price, 0)) / p.price) * 100, 2) ELSE 0 END AS profit_margin
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                LEFT JOIN product_types pt ON pt.id = p.product_type_id
                {$whereSql}
                ORDER BY {$orderBy}
                LIMIT :limit OFFSET :offset";

        $st = $pdo->prepare($sql);
        foreach ($params as $k => $v) $st->bindValue($k, $v);
        $st->bindValue(':limit', $limit, PDO::PARAM_INT);
        $st->bindValue(':offset', $offset, PDO::PARAM_INT);
        $st->execute();
        $items = $st->fetchAll(PDO::FETCH_ASSOC);

        ProductService::hydrateProducts($pdo, $items, true);

        json_response([
            'success' => true,
            'data' => [
                'total'       => $total,
                'page'        => $page,
                'limit'       => $limit,
                'total_pages' => max(1, (int)ceil($total / $limit)),
                'items'       => $items
            ]
        ]);
    }

    // =========================================================================
    // POST: Tạo sản phẩm mới kèm Loại SP, Thuộc tính động, Biến thể, Ảnh & Combo
    // =========================================================================
    if ($method === 'POST') {
        $in = get_json_input();

        $name = sanitize_string($in['name'] ?? '', 200);
        $sku = strtoupper(sanitize_string($in['sku'] ?? '', 50));
        $categoryId = (int)($in['category_id'] ?? 0);
        $productTypeId = (int)($in['product_type_id'] ?? 0);
        $price = isset($in['price']) && is_numeric($in['price']) ? (float)$in['price'] : -1.0;
        $costPrice = isset($in['cost_price']) && $in['cost_price'] !== '' ? (float)$in['cost_price'] : 0.0;
        $salePrice = isset($in['sale_price']) && $in['sale_price'] !== '' && $in['sale_price'] !== null ? (float)$in['sale_price'] : null;
        $stockQty = isset($in['stock_quantity']) && $in['stock_quantity'] !== '' ? (int)$in['stock_quantity'] : 0;
        $reservedQty = isset($in['reserved_quantity']) && $in['reserved_quantity'] !== '' ? (int)$in['reserved_quantity'] : 0;

        if ($name === '' || $sku === '' || $categoryId <= 0 || $productTypeId <= 0) {
            json_response(['success' => false, 'message' => 'Vui lòng nhập đầy đủ Tên sản phẩm, SKU, Danh mục và Loại sản phẩm.'], 400);
        }
        if ($price < 0 || $costPrice < 0 || ($salePrice !== null && $salePrice < 0)) {
            json_response(['success' => false, 'message' => 'Giá bán, giá vốn và giá gốc không được là số âm.'], 400);
        }
        if ($stockQty < 0 || $reservedQty < 0) {
            json_response(['success' => false, 'message' => 'Số lượng tồn kho không được âm.'], 400);
        }

        // Kiểm tra danh mục và loại sản phẩm tồn tại
        $catChk = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE id = :id");
        $catChk->execute([':id' => $categoryId]);
        if ((int)$catChk->fetchColumn() === 0) {
            json_response(['success' => false, 'message' => 'Danh mục được chọn không tồn tại.'], 400);
        }

        $ptChk = $pdo->prepare("SELECT id, code FROM product_types WHERE id = :id LIMIT 1");
        $ptChk->execute([':id' => $productTypeId]);
        $ptypeRow = $ptChk->fetch(PDO::FETCH_ASSOC);
        if (!$ptypeRow) {
            json_response(['success' => false, 'message' => 'Loại sản phẩm được chọn không tồn tại.'], 400);
        }

        // Kiểm tra trùng SKU trên cả products và product_variants
        $chkSku = $pdo->prepare('SELECT COUNT(*) FROM products WHERE UPPER(sku) = :sku');
        $chkSku->execute([':sku' => $sku]);
        $chkVarSku = $pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE UPPER(sku) = :sku');
        $chkVarSku->execute([':sku' => $sku]);
        if ((int)$chkSku->fetchColumn() > 0 || (int)$chkVarSku->fetchColumn() > 0) {
            json_response(['success' => false, 'message' => "Mã SKU \"{$sku}\" đã tồn tại."], 409);
        }

        // Slug: từ chối nếu slug nhập tay bị trùng, hoặc tự sinh slug duy nhất
        $explicitSlug = trim((string)($in['slug'] ?? ''));
        if ($explicitSlug !== '') {
            $slug = ProductService::slugify($explicitSlug);
            if ($slug === '') json_response(['success' => false, 'message' => 'Slug sản phẩm không hợp lệ.'], 400);
            $chkSlug = $pdo->prepare('SELECT COUNT(*) FROM products WHERE slug = :s');
            $chkSlug->execute([':s' => $slug]);
            if ((int)$chkSlug->fetchColumn() > 0) {
                json_response(['success' => false, 'message' => "Slug \"{$slug}\" đã tồn tại cho sản phẩm khác."], 409);
            }
        } else {
            $base = ProductService::slugify($name) ?: 'san-pham';
            $slug = $base;
            $idx = 2;
            while (true) {
                $s = $pdo->prepare('SELECT COUNT(*) FROM products WHERE slug = :s');
                $s->execute([':s' => $slug]);
                if ((int)$s->fetchColumn() === 0) break;
                $slug = $base . '-' . $idx++;
            }
        }

        $imagesInput = is_array($in['images'] ?? null) ? $in['images'] : [];
        $thumbnail = trim((string)($in['thumbnail'] ?? ''));
        if ($thumbnail === '' && !empty($imagesInput)) {
            $firstImg = $imagesInput[0];
            $thumbnail = is_array($firstImg) ? trim((string)($firstImg['image_path'] ?? $firstImg['url'] ?? '')) : trim((string)$firstImg);
        }
        if ($thumbnail === '') {
            json_response(['success' => false, 'message' => 'Sản phẩm bắt buộc phải có ít nhất 1 hình ảnh đại diện.'], 400);
        }

        $legacyForm = ProductService::FORM_TO_TYPE_MAP[$ptypeRow['code']] ?? 'bo';
        $stockStatus = $stockQty <= 0 ? 'out_of_stock' : ($stockQty <= 5 ? 'low_stock' : 'in_stock');

        $pdo->beginTransaction();

        $sql = "INSERT INTO products (
                    name, category_id, product_type_id, sku, slug, price, cost_price, sale_price,
                    stock_quantity, reserved_quantity, stock_status, unit,
                    short_description, primary_flower, secondary_flower, stem_count, product_form,
                    color, color_name, size_dimensions, wrapping_paper, meaning, care_guide,
                    prep_time, delivery_conditions, replacement_policy, internal_note,
                    tags, thumbnail, is_featured, is_active, rating
                ) VALUES (
                    :name, :category_id, :product_type_id, :sku, :slug, :price, :cost_price, :sale_price,
                    :stock_quantity, :reserved_quantity, :stock_status, :unit,
                    :short_description, :primary_flower, :secondary_flower, :stem_count, :product_form,
                    :color, :color_name, :size_dimensions, :wrapping_paper, :meaning, :care_guide,
                    :prep_time, :delivery_conditions, :replacement_policy, :internal_note,
                    :tags, :thumbnail, :is_featured, :is_active, :rating
                )";
        $st = $pdo->prepare($sql);
        $st->execute([
            ':name'                => $name,
            ':category_id'         => $categoryId,
            ':product_type_id'     => $productTypeId,
            ':sku'                 => $sku,
            ':slug'                => $slug,
            ':price'               => $price,
            ':cost_price'          => $costPrice,
            ':sale_price'          => $salePrice,
            ':stock_quantity'      => $stockQty,
            ':reserved_quantity'   => $reservedQty,
            ':stock_status'        => $stockStatus,
            ':unit'                => isset($in['unit']) && trim((string)$in['unit']) !== '' ? sanitize_string($in['unit'], 50) : null,
            ':short_description'   => isset($in['short_description']) ? trim((string)$in['short_description']) : null,
            ':primary_flower'      => $in['primary_flower'] ?? null,
            ':secondary_flower'    => $in['secondary_flower'] ?? null,
            ':stem_count'          => isset($in['stem_count']) && $in['stem_count'] !== '' ? (string)$in['stem_count'] : null,
            ':product_form'        => $legacyForm,
            ':color'               => $in['color'] ?? null,
            ':color_name'          => $in['color_name'] ?? null,
            ':size_dimensions'     => $in['size_dimensions'] ?? null,
            ':wrapping_paper'      => $in['wrapping_paper'] ?? null,
            ':meaning'             => $in['meaning'] ?? null,
            ':care_guide'          => $in['care_guide'] ?? null,
            ':prep_time'           => isset($in['prep_time']) && trim((string)$in['prep_time']) !== '' ? sanitize_string($in['prep_time'], 100) : null,
            ':delivery_conditions' => isset($in['delivery_conditions']) && trim((string)$in['delivery_conditions']) !== '' ? sanitize_string($in['delivery_conditions'], 255) : null,
            ':replacement_policy'  => isset($in['replacement_policy']) && trim((string)$in['replacement_policy']) !== '' ? sanitize_string($in['replacement_policy'], 255) : null,
            ':internal_note'       => isset($in['internal_note']) && trim((string)$in['internal_note']) !== '' ? trim((string)$in['internal_note']) : null,
            ':tags'                => $in['tags'] ?? null,
            ':thumbnail'           => sanitize_string($thumbnail, 500),
            ':is_featured'         => !empty($in['is_featured']) ? 1 : 0,
            ':is_active'           => array_key_exists('is_active', $in) ? (!empty($in['is_active']) ? 1 : 0) : 1,
            ':rating'              => (float)($in['rating'] ?? 5.0),
        ]);
        $newId = (int)$pdo->lastInsertId();

        // Lưu giá trị thuộc tính động (kiểm tra kiểu dữ liệu & trường bắt buộc)
        $attrValues = is_array($in['attributes'] ?? null) ? $in['attributes'] : [];
        ProductService::saveProductAttributes($pdo, $newId, $productTypeId, $attrValues, true, true);
        ProductService::syncLegacyMirrorColumns($pdo, $newId, $productTypeId);

        // Lưu thư viện hình ảnh
        ProductService::syncProductImages($pdo, $newId, $imagesInput, $thumbnail);

        // Lưu danh sách biến thể (nếu có)
        if (!empty($in['variants']) && is_array($in['variants'])) {
            ProductService::syncProductVariants($pdo, $newId, $in['variants']);
        }

        // Lưu thành phần combo nếu là loại Combo
        if ($ptypeRow['code'] === 'combo') {
            $comboItems = is_array($in['combo_items'] ?? null) ? $in['combo_items'] : [];
            ProductService::syncComboItems($pdo, $newId, $comboItems);
        }

        log_activity($adminId, 'create_product', 'products', $newId, "Tạo sản phẩm {$name} (SKU: {$sku}, Loại: {$ptypeRow['code']})");
        $pdo->commit();

        json_response([
            'success' => true,
            'message' => "Tạo sản phẩm \"{$name}\" thành công!",
            'data'    => ['id' => $newId, 'slug' => $slug, 'sku' => $sku]
        ], 201);
    }

    // =========================================================================
    // PUT: Cập nhật sản phẩm kèm bảo vệ đổi loại SP & đồng bộ thực thể con
    // =========================================================================
    if ($method === 'PUT') {
        $in = get_json_input();
        $id = (int)($_GET['id'] ?? ($in['id'] ?? 0));
        if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu id sản phẩm.'], 400);

        $curStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $curStmt->execute([':id' => $id]);
        $cur = $curStmt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) json_response(['success' => false, 'message' => 'Sản phẩm không tồn tại.'], 404);

        if (empty($in)) json_response(['success' => false, 'message' => 'Không có dữ liệu cập nhật.'], 400);

        $newTypeId = array_key_exists('product_type_id', $in) ? (int)$in['product_type_id'] : (int)($cur['product_type_id'] ?? 0);
        if ($newTypeId <= 0) {
            json_response(['success' => false, 'message' => 'Loại sản phẩm không hợp lệ.'], 400);
        }

        $ptChk = $pdo->prepare("SELECT id, code FROM product_types WHERE id = :id LIMIT 1");
        $ptChk->execute([':id' => $newTypeId]);
        $ptypeRow = $ptChk->fetch(PDO::FETCH_ASSOC);
        if (!$ptypeRow) {
            json_response(['success' => false, 'message' => 'Loại sản phẩm không tồn tại.'], 400);
        }

        // Chặn mất dữ liệu âm thầm khi chuyển đổi product_type_id
        $typeChanged = ((int)($cur['product_type_id'] ?? 0) > 0) && ($newTypeId !== (int)$cur['product_type_id']);
        if ($typeChanged) {
            $preview = ProductService::previewTypeChange($pdo, $id, $newTypeId);
            if ($preview['has_existing_data'] && $preview['dropped_count'] > 0 && empty($in['confirm_type_change'])) {
                json_response([
                    'success' => false,
                    'code'    => 'CONFIRM_TYPE_CHANGE',
                    'preview' => $preview,
                    'message' => "Thay đổi loại sản phẩm sẽ gỡ bỏ {$preview['dropped_count']} thuộc tính không tương thích của loại cũ. Vui lòng xác nhận chuyển đổi."
                ], 409);
            }
        }

        // Kiểm tra số hợp lệ & ràng buộc duy nhất
        if (array_key_exists('price', $in) && (!is_numeric($in['price']) || (float)$in['price'] < 0)) {
            json_response(['success' => false, 'message' => 'Giá bán không được âm.'], 400);
        }
        if (array_key_exists('cost_price', $in) && $in['cost_price'] !== '' && (!is_numeric($in['cost_price']) || (float)$in['cost_price'] < 0)) {
            json_response(['success' => false, 'message' => 'Giá vốn không được âm.'], 400);
        }
        if (array_key_exists('sale_price', $in) && $in['sale_price'] !== '' && $in['sale_price'] !== null && (!is_numeric($in['sale_price']) || (float)$in['sale_price'] < 0)) {
            json_response(['success' => false, 'message' => 'Giá gốc không được âm.'], 400);
        }
        if (array_key_exists('stock_quantity', $in) && (!is_numeric($in['stock_quantity']) || (int)$in['stock_quantity'] < 0)) {
            json_response(['success' => false, 'message' => 'Số lượng tồn kho không được âm.'], 400);
        }
        if (array_key_exists('sku', $in)) {
            $newSku = strtoupper(sanitize_string($in['sku'], 50));
            if ($newSku === '') json_response(['success' => false, 'message' => 'Mã SKU không được trống.'], 400);
            $s = $pdo->prepare('SELECT COUNT(*) FROM products WHERE UPPER(sku) = :sku AND id != :id');
            $s->execute([':sku' => $newSku, ':id' => $id]);
            $sv = $pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE UPPER(sku) = :sku');
            $sv->execute([':sku' => $newSku]);
            if ((int)$s->fetchColumn() > 0 || (int)$sv->fetchColumn() > 0) {
                json_response(['success' => false, 'message' => "Mã SKU \"{$newSku}\" đã tồn tại cho sản phẩm khác."], 409);
            }
            $in['sku'] = $newSku;
        }
        if (array_key_exists('slug', $in) && trim((string)$in['slug']) !== '') {
            $newSlug = ProductService::slugify((string)$in['slug']);
            if ($newSlug === '') json_response(['success' => false, 'message' => 'Slug sản phẩm không hợp lệ.'], 400);
            $chkSl = $pdo->prepare('SELECT COUNT(*) FROM products WHERE slug = :s AND id != :id');
            $chkSl->execute([':s' => $newSlug, ':id' => $id]);
            if ((int)$chkSl->fetchColumn() > 0) {
                json_response(['success' => false, 'message' => "Slug \"{$newSlug}\" đã được sử dụng cho sản phẩm khác."], 409);
            }
            $in['slug'] = $newSlug;
        }

        $pdo->beginTransaction();

        $allowed = [
            'name', 'category_id', 'product_type_id', 'sku', 'slug', 'price', 'cost_price', 'sale_price',
            'stock_quantity', 'reserved_quantity', 'unit', 'short_description', 'primary_flower', 'secondary_flower',
            'stem_count', 'product_form', 'color', 'color_name', 'size_dimensions', 'wrapping_paper',
            'care_guide', 'prep_time', 'delivery_conditions', 'replacement_policy', 'internal_note',
            'gallery', 'meaning', 'tags', 'thumbnail', 'is_featured', 'is_active', 'rating'
        ];

        $in['product_type_id'] = $newTypeId;
        $in['product_form'] = ProductService::FORM_TO_TYPE_MAP[$ptypeRow['code']] ?? ($cur['product_form'] ?? 'bo');

        $sets = [];
        $params = [':id' => $id];

        foreach ($allowed as $f) {
            if (array_key_exists($f, $in)) {
                $val = $in[$f];
                if ($f === 'gallery' && is_array($val)) {
                    $val = json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                $sets[] = "`{$f}` = :{$f}";
                $params[":{$f}"] = $val;
            }
        }

        if (array_key_exists('stock_quantity', $in)) {
            $sq = (int)$in['stock_quantity'];
            $sets[] = '`stock_status` = :stock_status';
            $params[':stock_status'] = $sq <= 0 ? 'out_of_stock' : ($sq <= 5 ? 'low_stock' : 'in_stock');
        }

        if (!empty($sets)) {
            $pdo->prepare('UPDATE products SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id')->execute($params);
        }

        if (isset($in['attributes']) && is_array($in['attributes'])) {
            ProductService::saveProductAttributes($pdo, $id, $newTypeId, $in['attributes'], true, true);
            ProductService::syncLegacyMirrorColumns($pdo, $id, $newTypeId);
        } elseif ($typeChanged) {
            ProductService::saveProductAttributes($pdo, $id, $newTypeId, [], true, true);
            ProductService::syncLegacyMirrorColumns($pdo, $id, $newTypeId);
        }

        if (isset($in['images']) && is_array($in['images'])) {
            $fallbackThumb = trim((string)($in['thumbnail'] ?? $cur['thumbnail'] ?? ''));
            ProductService::syncProductImages($pdo, $id, $in['images'], $fallbackThumb);
        } elseif (array_key_exists('thumbnail', $in) && trim((string)$in['thumbnail']) !== '') {
            $thumb = trim((string)$in['thumbnail']);
            if (!ProductService::isSafeImageUrl($thumb)) {
                throw new InvalidArgumentException('Đường dẫn ảnh đại diện không hợp lệ.');
            }
            $pdo->prepare("UPDATE product_images SET image_path = :p WHERE product_id = :pid AND is_primary = 1")
                ->execute([':p' => $thumb, ':pid' => $id]);
        }

        if (isset($in['variants']) && is_array($in['variants'])) {
            ProductService::syncProductVariants($pdo, $id, $in['variants']);
        }

        if ($ptypeRow['code'] === 'combo') {
            if (isset($in['combo_items']) && is_array($in['combo_items'])) {
                ProductService::syncComboItems($pdo, $id, $in['combo_items']);
            }
        } elseif ($typeChanged) {
            $pdo->prepare("DELETE FROM product_combo_items WHERE combo_product_id = :pid")->execute([':pid' => $id]);
        }

        log_activity($adminId, 'update_product', 'products', $id, "Cập nhật sản phẩm #{$id} ({$cur['name']})");
        $pdo->commit();

        json_response(['success' => true, 'message' => 'Cập nhật sản phẩm thành công!']);
    }

    // =========================================================================
    // DELETE: Lưu trữ an toàn nếu đã có đơn hàng; xóa vĩnh viễn nếu chưa dùng & force=1
    // =========================================================================
    if ($method === 'DELETE') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu id sản phẩm.'], 400);

        $chkOrder = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = :id');
        $chkOrder->execute([':id' => $id]);
        $orderCount = (int)$chkOrder->fetchColumn();

        $chkComboRef = $pdo->prepare('SELECT COUNT(*) FROM product_combo_items WHERE component_product_id = :id');
        $chkComboRef->execute([':id' => $id]);
        $comboRefCount = (int)$chkComboRef->fetchColumn();

        $force = (string)($_GET['force'] ?? '0') === '1';

        if ($orderCount > 0 || $comboRefCount > 0) {
            $pdo->prepare('UPDATE products SET is_active = 0 WHERE id = :id')->execute([':id' => $id]);
            json_response([
                'success' => true,
                'action'  => 'archived',
                'message' => "Sản phẩm đang liên kết với {$orderCount} dòng đơn hàng / {$comboRefCount} combo. Hệ thống đã chuyển sang Tạm ẩn an toàn để bảo toàn dữ liệu."
            ]);
        }

        if ($force) {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM product_attribute_values WHERE product_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM product_images WHERE product_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM product_combo_items WHERE combo_product_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM product_variants WHERE product_id = :id')->execute([':id' => $id]);
            $pdo->prepare('DELETE FROM products WHERE id = :id')->execute([':id' => $id]);
            log_activity($adminId, 'delete_product', 'products', $id, "Xóa vĩnh viễn sản phẩm #{$id}");
            $pdo->commit();
            json_response(['success' => true, 'action' => 'deleted', 'message' => 'Đã xóa vĩnh viễn sản phẩm khỏi hệ thống.']);
        }

        $pdo->prepare('UPDATE products SET is_active = 0 WHERE id = :id')->execute([':id' => $id]);
        json_response(['success' => true, 'action' => 'archived', 'message' => 'Đã lưu trữ mẫu sản phẩm (tạm ẩn khỏi website).']);
    }

    json_response(['success' => false, 'message' => 'Phương thức HTTP không được hỗ trợ.'], 405);
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $httpCode = ((int)$e->getCode() === 409) ? 409 : 400;
    json_response(['success' => false, 'message' => $e->getMessage()], $httpCode);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Admin Products] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi hệ thống khi xử lý sản phẩm: ' . $e->getMessage()], 500);
}
