<?php
declare(strict_types=1);

/**
 * GET /api/products.php
 * API Sản phẩm Client: hỗ trợ lọc theo category, product_type, price, color, từ khóa,
 * bộ lọc thuộc tính động (JSON `filters` hoặc `attr[code]`), sắp xếp, phân trang,
 * và xem chi tiết theo ?id=X hoặc ?slug=XXX. Không bao giờ trả về cost_price hay internal_note.
 */
require_once __DIR__ . '/../core/bootstrap.php';

api_only_method('GET');

try {
    $pdo = getDBConnection();

    // Truy vấn chi tiết 1 sản phẩm (?id=X hoặc ?slug=XXX)
    $singleId = (int)($_GET['id'] ?? 0);
    $singleSlug = trim((string)($_GET['slug'] ?? ''));
    if ($singleId > 0 || $singleSlug !== '') {
        $cond = $singleId > 0 ? 'p.id = :val' : 'p.slug = :val';
        $st = $pdo->prepare("
            SELECT p.id, p.category_id, p.product_type_id, p.sku, p.name, p.slug, p.price, p.sale_price,
                   p.stock_quantity, p.reserved_quantity, p.stock_status, p.unit,
                   p.short_description, p.primary_flower, p.secondary_flower,
                   p.stem_count, p.product_form, p.color, p.color_name, p.size_dimensions,
                   p.wrapping_paper, p.care_guide, p.prep_time, p.delivery_conditions, p.replacement_policy,
                   p.gallery, p.meaning, p.tags, p.thumbnail AS image, p.thumbnail, p.thumbnail_small,
                   p.is_featured, p.has_variants, p.rating, p.reviews_count AS reviewsCount,
                   c.name AS categoryName, c.slug AS categorySlug
            FROM products p
            INNER JOIN categories c ON p.category_id = c.id AND c.is_active = 1 AND c.status = 'active'
            LEFT JOIN product_types pt ON pt.id = p.product_type_id
            WHERE {$cond} AND p.is_active = 1 AND (pt.id IS NULL OR pt.status = 'active')
            LIMIT 1
        ");
        $st->execute([':val' => $singleId > 0 ? $singleId : $singleSlug]);
        $prod = $st->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_response(['success' => false, 'message' => 'Sản phẩm không tồn tại hoặc đã ngừng kinh doanh.'], 404);
        }

        formatClientProductRow($prod);
        $arr = [$prod];
        ProductService::hydrateProducts($pdo, $arr, false);
        $full = $arr[0];

        // Tải tối đa 4 sản phẩm liên quan đang bán (cùng danh mục hoặc cùng loại sản phẩm)
        $relStmt = $pdo->prepare("
            SELECT p.id, p.category_id, p.product_type_id, p.sku, p.name, p.slug, p.price, p.sale_price,
                   p.stock_quantity, p.reserved_quantity, p.stock_status, p.unit,
                   p.short_description, p.primary_flower, p.secondary_flower,
                   p.stem_count, p.product_form, p.color, p.color_name, p.size_dimensions,
                   p.wrapping_paper, p.care_guide, p.gallery, p.meaning, p.tags,
                   p.thumbnail AS image, p.thumbnail, p.thumbnail_small, p.has_variants, p.rating, p.reviews_count AS reviewsCount,
                   c.name AS categoryName, c.slug AS categorySlug
            FROM products p
            INNER JOIN categories c ON p.category_id = c.id AND c.is_active = 1 AND c.status = 'active'
            LEFT JOIN product_types pt ON pt.id = p.product_type_id
            WHERE p.is_active = 1 AND p.id != :pid
              AND (pt.id IS NULL OR pt.status = 'active')
              AND (p.product_type_id = :ptid OR p.category_id = :cid)
            ORDER BY (p.product_type_id = :ptid2) DESC, p.reviews_count DESC
            LIMIT 4
        ");
        $relStmt->execute([
            ':pid'   => (int)$full['id'],
            ':ptid'  => (int)($full['product_type_id'] ?? 0),
            ':ptid2' => (int)($full['product_type_id'] ?? 0),
            ':cid'   => (int)$full['category_id'],
        ]);
        $related = $relStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($related as &$rp) {
            formatClientProductRow($rp);
        }
        ProductService::hydrateProducts($pdo, $related, false);
        $full['related_products'] = $related;

        json_response(['success' => true, 'data' => $full]);
    }

    // Truy vấn danh sách sản phẩm
    $category    = trim((string)($_GET['category'] ?? 'all'));
    $productType = trim((string)($_GET['product_type'] ?? 'all'));
    $price       = trim((string)($_GET['price'] ?? 'all'));
    $color       = trim((string)($_GET['color'] ?? 'all'));
    $q           = trim((string)($_GET['q'] ?? ''));
    $sort        = trim((string)($_GET['sort'] ?? 'popular'));
    $page        = max(1, (int)($_GET['page'] ?? 1));
    $limit       = max(1, min(100, (int)($_GET['limit'] ?? 100)));
    $offset      = ($page - 1) * $limit;

    // Alias mapping cho đường dẫn truyền thống
    if ($category === 'lan-ho-diep') {
        $category = 'thiet-ke-dac-biet';
    }

    $where = [
        'p.is_active = 1',
        'c.is_active = 1',
        "c.status = 'active'",
        "(pt.id IS NULL OR pt.status = 'active')"
    ];
    $params = [];

    if ($category !== '' && $category !== 'all') {
        $where[] = 'c.slug = :category';
        $params[':category'] = $category;
    }

    if ($productType !== '' && $productType !== 'all') {
        if (ctype_digit($productType)) {
            $where[] = 'p.product_type_id = :ptype_id';
            $params[':ptype_id'] = (int)$productType;
        } else {
            $where[] = '(pt.code = :ptype_code OR pt.slug = :ptype_slug)';
            $params[':ptype_code'] = $productType;
            $params[':ptype_slug'] = $productType;
        }
    }

    if ($price === 'under-500') {
        $where[] = 'p.price < 500000';
    } elseif ($price === '500-1000') {
        $where[] = '(p.price >= 500000 AND p.price <= 1000000)';
    } elseif ($price === '1000-2000') {
        $where[] = '(p.price > 1000000 AND p.price <= 2000000)';
    } elseif ($price === 'above-2000') {
        $where[] = 'p.price > 2000000';
    }

    if ($color !== '' && $color !== 'all') {
        $where[] = '(p.color = :color OR EXISTS (SELECT 1 FROM product_attribute_values pav_c INNER JOIN attributes a_c ON a_c.id = pav_c.attribute_id WHERE pav_c.product_id = p.id AND a_c.code = "dominant_color" AND JSON_UNQUOTE(JSON_EXTRACT(pav_c.value_json, "$.value")) = :color2))';
        $params[':color'] = $color;
        $params[':color2'] = $color;
    }

    if ($q !== '') {
        $where[] = '(p.name LIKE :kw1 OR p.primary_flower LIKE :kw2 OR p.secondary_flower LIKE :kw3 OR p.color_name LIKE :kw4 OR p.meaning LIKE :kw5 OR c.name LIKE :kw6 OR p.sku LIKE :kw7 OR p.short_description LIKE :kw8 OR pt.name LIKE :kw9 OR EXISTS (SELECT 1 FROM product_attribute_values pav_s WHERE pav_s.product_id = p.id AND pav_s.value_text LIKE :kw10))';
        $kw = '%' . $q . '%';
        for ($k = 1; $k <= 10; $k++) {
            $params[":kw{$k}"] = $kw;
        }
    }

    // Lọc theo thuộc tính động (?filters={"bouquet_style":"han-quoc"} hoặc ?attr[code]=val)
    $dynamicFilters = [];
    if (!empty($_GET['filters'])) {
        $decoded = json_decode((string)$_GET['filters'], true);
        if (is_array($decoded)) {
            $dynamicFilters = $decoded;
        }
    }
    if (!empty($_GET['attr']) && is_array($_GET['attr'])) {
        $dynamicFilters = array_merge($dynamicFilters, $_GET['attr']);
    }

    $attrMeta = [];
    if (!empty($dynamicFilters)) {
        foreach ($pdo->query("SELECT id, code, data_type FROM attributes WHERE is_active = 1")->fetchAll(PDO::FETCH_ASSOC) as $am) {
            $attrMeta[$am['code']] = $am;
        }
        $fIdx = 0;
        foreach ($dynamicFilters as $attrCode => $attrVal) {
            $attrCode = trim((string)$attrCode);
            $valStr = is_array($attrVal) ? '' : trim((string)$attrVal);
            if ($attrCode === '' || !isset($attrMeta[$attrCode]) || ($valStr === '' && !is_array($attrVal)) || $valStr === 'all') {
                continue;
            }
            $meta = $attrMeta[$attrCode];
            $aid = (int)$meta['id'];
            $dtype = (string)$meta['data_type'];
            $fIdx++;
            $pKey = ":fval_{$fIdx}";

            if ($dtype === 'multi_select') {
                $targetVal = is_array($attrVal) ? trim((string)($attrVal[0] ?? '')) : $valStr;
                if ($targetVal === '' || $targetVal === 'all') continue;
                $pKeyA = ":fval_{$fIdx}_a";
                $pKeyB = ":fval_{$fIdx}_b";
                $where[] = "EXISTS (SELECT 1 FROM product_attribute_values pav_{$fIdx} WHERE pav_{$fIdx}.product_id = p.id AND pav_{$fIdx}.attribute_id = {$aid} AND (JSON_CONTAINS(pav_{$fIdx}.value_json, {$pKeyA}) OR pav_{$fIdx}.value_text LIKE {$pKeyB}))";
                $params[$pKeyA] = json_encode($targetVal, JSON_UNESCAPED_UNICODE);
                $params[$pKeyB] = '%' . $targetVal . '%';
            } elseif ($dtype === 'select') {
                $pKeyA = ":fval_{$fIdx}_a";
                $pKeyB = ":fval_{$fIdx}_b";
                $where[] = "EXISTS (SELECT 1 FROM product_attribute_values pav_{$fIdx} WHERE pav_{$fIdx}.product_id = p.id AND pav_{$fIdx}.attribute_id = {$aid} AND (JSON_UNQUOTE(JSON_EXTRACT(pav_{$fIdx}.value_json, '$.value')) = {$pKeyA} OR pav_{$fIdx}.value_text = {$pKeyB}))";
                $params[$pKeyA] = $valStr;
                $params[$pKeyB] = $valStr;
            } elseif ($dtype === 'number' || $dtype === 'decimal' || $dtype === 'boolean') {
                if (!is_numeric($valStr)) continue;
                $where[] = "EXISTS (SELECT 1 FROM product_attribute_values pav_{$fIdx} WHERE pav_{$fIdx}.product_id = p.id AND pav_{$fIdx}.attribute_id = {$aid} AND pav_{$fIdx}.value_number = {$pKey})";
                $params[$pKey] = (float)$valStr;
            } else {
                $where[] = "EXISTS (SELECT 1 FROM product_attribute_values pav_{$fIdx} WHERE pav_{$fIdx}.product_id = p.id AND pav_{$fIdx}.attribute_id = {$aid} AND pav_{$fIdx}.value_text LIKE {$pKey})";
                $params[$pKey] = '%' . $valStr . '%';
            }
        }
    }

    $orderBy = 'p.reviews_count DESC, p.rating DESC';
    if ($sort === 'newest') $orderBy = 'p.id DESC';
    elseif ($sort === 'price-asc') $orderBy = 'p.price ASC';
    elseif ($sort === 'price-desc') $orderBy = 'p.price DESC';
    elseif ($sort === 'rating') $orderBy = 'p.rating DESC, p.reviews_count DESC';

    $whereSql = implode(' AND ', $where);

    $cntStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM products p
        INNER JOIN categories c ON p.category_id = c.id
        LEFT JOIN product_types pt ON pt.id = p.product_type_id
        WHERE {$whereSql}
    ");
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $sql = "SELECT p.id, p.category_id, p.product_type_id, p.sku, p.name, p.slug, p.price, p.sale_price,
                   p.stock_quantity, p.reserved_quantity, p.stock_status, p.unit,
                   p.short_description, p.primary_flower, p.secondary_flower,
                   p.stem_count, p.product_form, p.color, p.color_name, p.size_dimensions,
                   p.wrapping_paper, p.care_guide, p.prep_time, p.delivery_conditions, p.replacement_policy,
                   p.gallery, p.meaning, p.tags,
                   p.thumbnail AS image, p.thumbnail, p.thumbnail_small, p.has_variants, p.rating, p.reviews_count AS reviewsCount,
                   c.name AS categoryName, c.slug AS categorySlug
            FROM products p
            INNER JOIN categories c ON p.category_id = c.id
            LEFT JOIN product_types pt ON pt.id = p.product_type_id
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as &$p) {
        formatClientProductRow($p);
    }
    unset($p);

    ProductService::hydrateProducts($pdo, $products, false);

    json_response([
        'success'    => true,
        'count'      => count($products),
        'total'      => $total,
        'pagination' => [
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ],
        'data'       => $products
    ]);
} catch (Throwable $e) {
    error_log('[Products API Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi truy vấn danh sách sản phẩm: ' . $e->getMessage()], 500);
}

function formatClientProductRow(array &$p): void
{
    $p['id'] = (int)$p['id'];
    $p['category_id'] = (int)$p['category_id'];
    $p['product_type_id'] = $p['product_type_id'] !== null ? (int)$p['product_type_id'] : null;
    $p['price'] = (float)$p['price'];
    $p['originalPrice'] = $p['sale_price'] ? (float)$p['sale_price'] : (float)$p['price'];
    $p['stock_quantity'] = (int)$p['stock_quantity'];
    $p['reserved_quantity'] = (int)($p['reserved_quantity'] ?? 0);
    $p['stem_count'] = (isset($p['stem_count']) && trim((string)$p['stem_count']) !== '') ? (string)$p['stem_count'] : null;
    $p['rating'] = (float)$p['rating'];
    $p['reviewsCount'] = (int)$p['reviewsCount'];
    $p['has_variants'] = (int)($p['has_variants'] ?? 0);
    $p['tags'] = !empty($p['tags']) ? array_values(array_filter(array_map('trim', explode(',', (string)$p['tags'])))) : [];
    $p['gallery'] = !empty($p['gallery']) ? (json_decode((string)$p['gallery'], true) ?: []) : [];
    $p['flowerTypes'] = $p['primary_flower'];
    $p['size'] = $p['size_dimensions'];
    $p['colorName'] = $p['color_name'];
}
