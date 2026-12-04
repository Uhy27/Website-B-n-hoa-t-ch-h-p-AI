<?php
declare(strict_types=1);

/**
 * Bloomora - Product, Stock, Promotion & Floral News Context Service
 * Cung cấp dữ liệu thực từ MySQL để AI Agent tư vấn chính xác, không bịa đặt.
 */
class ProductContextService
{
    private PDO $pdo;
    private ProductRecommendationService $recommender;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDBConnection();
        $this->recommender = new ProductRecommendationService($this->pdo);
    }

    /**
     * Tìm kiếm & chấm điểm sản phẩm phù hợp theo tiêu chí thực từ khách hàng.
     */
    public function searchRecommendations(array $criteria): array
    {
        $limit = max(1, min(6, (int)($criteria['limit'] ?? 4)));
        $criteria['limit'] = $limit;
        $rawProducts = $this->recommender->searchProducts($criteria);
        $cards = $this->formatProductCards($rawProducts);

        return [
            'count'    => count($cards),
            'products' => $cards,
        ];
    }

    /**
     * Kiểm tra tồn kho & giá thực tế của một hoặc nhiều mẫu hoa theo tên, SKU hoặc ID.
     */
    public function checkProductStock(string $query): array
    {
        $clean = trim($query);
        if ($clean === '') {
            return ['found' => false, 'items' => []];
        }

        $sql = "SELECT p.id, p.sku, p.name, p.short_description, p.price, p.sale_price,
                       p.stock_quantity, p.reserved_quantity, p.stock_status, p.prep_time,
                       p.delivery_conditions, p.primary_flower, p.color_name, p.product_form,
                       p.thumbnail, p.rating, p.reviews_count, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.is_active = 1 ";
        $params = [];

        if (preg_match('/^(?:#?prd|id[:\s#]*)?(\d{1,6})$/i', $clean, $m)) {
            $sql .= "AND p.id = :pid ";
            $params[':pid'] = (int)$m[1];
        } else {
            $like = '%' . $clean . '%';
            $sql .= "AND (p.sku LIKE :q1 OR p.name LIKE :q2 OR p.primary_flower LIKE :q3 OR p.tags LIKE :q4) ";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $sql .= "ORDER BY (p.stock_quantity > 0) DESC, p.reviews_count DESC LIMIT 5";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $items = [];
        foreach ($rows as $row) {
            $avail = max(0, (int)$row['stock_quantity'] - (int)$row['reserved_quantity']);
            $salePrice = ($row['sale_price'] !== null && (float)$row['sale_price'] > 0 && (float)$row['sale_price'] < (float)$row['price'])
                ? (float)$row['sale_price'] : null;
            $effectivePrice = $salePrice ?? (float)$row['price'];

            $items[] = [
                'id'                      => (int)$row['id'],
                'sku'                     => $row['sku'],
                'name'                    => $row['name'],
                'category_name'           => $row['category_name'] ?? 'Hoa tươi',
                'price'                   => (float)$row['price'],
                'sale_price'              => $salePrice,
                'effective_price'         => $effectivePrice,
                'formatted_price'         => number_format($effectivePrice, 0, ',', '.') . 'đ',
                'formatted_original_price'=> $salePrice !== null ? number_format((float)$row['price'], 0, ',', '.') . 'đ' : null,
                'stock_quantity'          => (int)$row['stock_quantity'],
                'available_quantity'      => $avail,
                'stock_status'            => $row['stock_status'],
                'is_available'            => $avail > 0 && $row['stock_status'] !== 'out_of_stock',
                'prep_time'               => $row['prep_time'],
                'delivery_conditions'     => $row['delivery_conditions'],
                'primary_flower'          => $row['primary_flower'],
                'color_name'              => $row['color_name'],
                'thumbnail'               => $row['thumbnail'],
                'rating'                  => (float)$row['rating'],
                'reviews_count'           => (int)$row['reviews_count'],
                'product_url'             => 'index.php#product-' . (int)$row['id'],
            ];
        }

        return [
            'found' => count($items) > 0,
            'items' => $items,
        ];
    }

    /**
     * Lấy danh sách voucher khuyến mãi đang hoạt động & sản phẩm giảm giá thực tế.
     */
    public function getActivePromotionsAndVouchers(): array
    {
        $vStmt = $this->pdo->query(
            "SELECT code, program_name, description, discount_type, discount_value,
                    min_order_value, max_discount_amount, max_discount_per_order,
                    usage_limit, used_count, start_at, end_at
             FROM vouchers
             WHERE is_active = 1
               AND status = 'active'
               AND start_at <= NOW()
               AND end_at >= NOW()
               AND used_count < usage_limit
             ORDER BY end_at ASC
             LIMIT 6"
        );
        $vouchers = [];
        foreach ($vStmt->fetchAll() as $v) {
            $maxCap = $v['max_discount_amount'] ?? $v['max_discount_per_order'];
            $vouchers[] = [
                'code'              => $v['code'],
                'program_name'      => $v['program_name'] ?: $v['code'],
                'description'       => $v['description'],
                'discount_type'     => $v['discount_type'],
                'discount_value'    => (float)$v['discount_value'],
                'min_order_value'   => (float)$v['min_order_value'],
                'max_discount'      => $maxCap !== null ? (float)$maxCap : null,
                'remaining_uses'    => max(0, (int)$v['usage_limit'] - (int)$v['used_count']),
                'valid_until'       => $v['end_at'],
            ];
        }

        $pStmt = $this->pdo->query(
            "SELECT p.id, p.sku, p.name, p.price, p.sale_price, p.stock_quantity,
                    p.stock_status, p.primary_flower, p.thumbnail, p.rating,
                    p.reviews_count, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.is_active = 1
               AND p.stock_quantity > 0
               AND p.sale_price IS NOT NULL
               AND p.sale_price > 0
               AND p.sale_price < p.price
             ORDER BY ((p.price - p.sale_price) / p.price) DESC, p.reviews_count DESC
             LIMIT 4"
        );
        $discounted = $this->formatProductCards($pStmt->fetchAll());

        return [
            'vouchers'            => $vouchers,
            'discounted_products' => $discounted,
        ];
    }

    /**
     * Lấy bài viết Tin tức hoa mới nhất / phù hợp từ khóa trên Bloomora.
     */
    public function getFloralNewsHighlights(string $keyword = '', int $limit = 4): array
    {
        $limit = max(1, min(6, $limit));
        $clean = trim($keyword);
        $sql = "SELECT np.id, np.title, np.slug, np.excerpt, np.published_at,
                       nc.name AS category_name
                FROM news_posts np
                LEFT JOIN news_categories nc ON nc.id = np.category_id
                WHERE np.status = 'published' ";
        $params = [];

        if ($clean !== '') {
            $like = '%' . $clean . '%';
            $sql .= "AND (np.title LIKE :kw1 OR np.excerpt LIKE :kw2 OR np.seo_keywords LIKE :kw3) ";
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
            $params[':kw3'] = $like;
        }

        $sql .= "ORDER BY np.is_featured DESC, COALESCE(np.published_at, np.created_at) DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $articles = [];
        foreach ($stmt->fetchAll() as $row) {
            $articles[] = [
                'id'            => (int)$row['id'],
                'title'         => $row['title'],
                'category_name' => $row['category_name'] ?? 'Tin tức hoa',
                'excerpt'       => $row['excerpt'],
                'published_at'  => $row['published_at'],
                'url'           => 'news-detail.php?slug=' . urlencode((string)$row['slug']),
            ];
        }

        return [
            'count'    => count($articles),
            'articles' => $articles,
        ];
    }

    /**
     * Chuẩn hóa dữ liệu thẻ sản phẩm gửi lên AI & Frontend UI.
     */
    public function formatProductCards(array $products): array
    {
        $cards = [];
        foreach ($products as $p) {
            $price = (float)($p['price'] ?? 0);
            $rawSale = isset($p['sale_price']) && $p['sale_price'] !== null ? (float)$p['sale_price'] : null;
            $salePrice = ($rawSale !== null && $rawSale > 0 && $rawSale < $price) ? $rawSale : null;
            $effectivePrice = $salePrice ?? $price;

            $cards[] = [
                'id'                       => (int)$p['id'],
                'sku'                      => (string)($p['sku'] ?? ''),
                'name'                     => (string)$p['name'],
                'category_name'            => (string)($p['category_name'] ?? 'Hoa tươi'),
                'primary_flower'           => (string)($p['primary_flower'] ?? ''),
                'price'                    => $price,
                'sale_price'               => $salePrice,
                'effective_price'          => $effectivePrice,
                'formatted_price'          => number_format($effectivePrice, 0, ',', '.') . 'đ',
                'formatted_original_price' => $salePrice !== null ? number_format($price, 0, ',', '.') . 'đ' : null,
                'stock_quantity'           => (int)($p['stock_quantity'] ?? 0),
                'stock_status'             => (string)($p['stock_status'] ?? 'in_stock'),
                'thumbnail'                => (string)($p['thumbnail'] ?? ''),
                'rating'                   => isset($p['rating']) ? (float)$p['rating'] : 5.0,
                'reviews_count'            => (int)($p['reviews_count'] ?? 0),
                'score'                    => isset($p['score']) ? (float)$p['score'] : null,
                'match_reasons'            => is_array($p['match_reasons'] ?? null) ? $p['match_reasons'] : [],
                'product_url'              => 'index.php#product-' . (int)$p['id'],
            ];
        }
        return $cards;
    }
}
