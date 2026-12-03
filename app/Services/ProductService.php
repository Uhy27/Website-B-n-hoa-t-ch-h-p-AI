<?php
declare(strict_types=1);

/**
 * BLOOMORA - ProductService
 * Xử lý Loại sản phẩm động, Kiểm tra/Gắn dữ liệu Thuộc tính theo loại,
 * Biến thể, Thư viện đa ảnh, Combo có cấu trúc, Tồn kho khả dụng & Tải ảnh an toàn.
 */
class ProductService
{
    public const FORM_TO_TYPE_MAP = [
        'bouquet'       => 'bo',
        'basket'        => 'gio',
        'box'           => 'hop',
        'vase'          => 'lang',
        'stand'         => 'ke',
        'wreath'        => 'ke',
        'orchid_pot'    => 'chau',
        'single_stem'   => 'bo',
        'combo'         => 'lang',
        'teddy'         => 'bo',
        'greeting_card' => 'hop',
        'accessory'     => 'gio',
    ];

    public static function slugify(string $text): string
    {
        if (function_exists('bloomora_slugify')) {
            return bloomora_slugify($text);
        }
        $s = mb_strtolower(trim($text), 'UTF-8');
        $s = preg_replace('/[^a-z0-9\s-]/', '', $s);
        $s = preg_replace('/[\s-]+/', '-', (string)$s);
        return trim((string)$s, '-');
    }

    /**
     * Tải danh sách loại sản phẩm kèm số lượng SP và các thuộc tính đã gán.
     */
    public static function getProductTypes(PDO $pdo, bool $onlyActive = false): array
    {
        $where = $onlyActive ? "WHERE pt.status = 'active'" : '';
        $sql = "
            SELECT pt.*,
                   COUNT(DISTINCT CASE WHEN p.is_active = 1 THEN p.id END) AS active_product_count,
                   COUNT(DISTINCT p.id) AS total_product_count
            FROM product_types pt
            LEFT JOIN products p ON p.product_type_id = pt.id
            {$where}
            GROUP BY pt.id
            ORDER BY pt.sort_order ASC, pt.id ASC
        ";
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['sort_order'] = (int)$r['sort_order'];
            $r['active_product_count'] = (int)$r['active_product_count'];
            $r['total_product_count'] = (int)$r['total_product_count'];
            $r['attributes'] = self::getAttributesForType($pdo, $r['id'], $onlyActive);
        }
        return $rows;
    }

    /**
     * Tải danh sách thuộc tính đã sắp xếp + lựa chọn đang hoạt động cho 1 product_type_id.
     */
    public static function getAttributesForType(PDO $pdo, int $typeId, bool $onlyVisibleClient = false): array
    {
        if ($typeId <= 0) {
            return [];
        }
        $visWhere = $onlyVisibleClient ? 'AND pta.is_visible = 1 AND a.is_active = 1' : 'AND a.is_active = 1';
        $st = $pdo->prepare("
            SELECT a.id, a.name, a.code, a.data_type, a.unit, a.description,
                   pta.is_required, pta.is_filterable AS type_filterable, a.is_filterable AS global_filterable,
                   pta.is_visible, pta.sort_order, pta.default_value
            FROM product_type_attributes pta
            INNER JOIN attributes a ON a.id = pta.attribute_id
            WHERE pta.product_type_id = :tid {$visWhere}
            ORDER BY pta.sort_order ASC, pta.id ASC
        ");
        $st->execute([':tid' => $typeId]);
        $attrs = $st->fetchAll(PDO::FETCH_ASSOC);
        if (empty($attrs)) {
            return [];
        }

        $attrIds = array_column($attrs, 'id');
        $ph = implode(',', array_fill(0, count($attrIds), '?'));
        $optStmt = $pdo->prepare("
            SELECT id, attribute_id, option_label, option_value, sort_order, is_active
            FROM attribute_options
            WHERE attribute_id IN ({$ph}) AND is_active = 1
            ORDER BY sort_order ASC, id ASC
        ");
        $optStmt->execute($attrIds);
        $optsByAttr = [];
        foreach ($optStmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $o['id'] = (int)$o['id'];
            $o['attribute_id'] = (int)$o['attribute_id'];
            $optsByAttr[$o['attribute_id']][] = $o;
        }

        foreach ($attrs as &$a) {
            $a['id'] = (int)$a['id'];
            $a['is_required'] = (int)$a['is_required'];
            $a['is_filterable'] = ((int)$a['type_filterable'] === 1 || (int)$a['global_filterable'] === 1) ? 1 : 0;
            $a['is_visible'] = (int)$a['is_visible'];
            $a['sort_order'] = (int)$a['sort_order'];
            $a['options'] = $optsByAttr[$a['id']] ?? [];
        }
        return $attrs;
    }

    /**
     * Kiểm tra hợp lệ và lưu giá trị thuộc tính động cho sản phẩm.
     * Bắt buộc khớp cấu trúc product_type_id và quy tắc từng kiểu dữ liệu.
     */
    public static function saveProductAttributes(
        PDO $pdo,
        int $productId,
        int $typeId,
        array $rawValues,
        bool $strictRequired = true,
        bool $removeIncompatible = true
    ): void {
        $typeAttrs = self::getAttributesForType($pdo, $typeId, false);
        $allowedAttrIds = [];
        $parsedRows = [];

        foreach ($typeAttrs as $schema) {
            $aid = (int)$schema['id'];
            $code = (string)$schema['code'];
            $name = (string)$schema['name'];
            $dtype = (string)$schema['data_type'];
            $isReq = (int)$schema['is_required'] === 1;
            $allowedAttrIds[] = $aid;

            // Hỗ trợ truyền dữ liệu theo mã code hoặc theo id của thuộc tính
            $hasKey = array_key_exists($code, $rawValues) || array_key_exists((string)$aid, $rawValues);
            $raw = $rawValues[$code] ?? ($rawValues[(string)$aid] ?? null);

            $isEmpty = self::isEmptyAttrValue($raw, $dtype);
            if ($isEmpty) {
                if ($strictRequired && $isReq) {
                    throw new InvalidArgumentException("Thuộc tính bắt buộc \"{$name}\" chưa được nhập.");
                }
                continue;
            }

            $normalized = self::normalizeAndValidateAttrValue($schema, $raw);
            $parsedRows[$aid] = [
                'code'         => $code,
                'value_text'   => $normalized['value_text'],
                'value_number' => $normalized['value_number'],
                'value_json'   => $normalized['value_json'],
            ];
        }

        if ($removeIncompatible) {
            if (!empty($allowedAttrIds)) {
                $ph = implode(',', array_fill(0, count($allowedAttrIds), '?'));
                $delSql = "DELETE FROM product_attribute_values WHERE product_id = ? AND attribute_id NOT IN ({$ph})";
                $pdo->prepare($delSql)->execute(array_merge([$productId], $allowedAttrIds));
            } else {
                $pdo->prepare("DELETE FROM product_attribute_values WHERE product_id = ?")->execute([$productId]);
            }
        }

        // Xóa các thuộc tính bị bỏ trống trong cùng loại sản phẩm
        foreach ($allowedAttrIds as $aid) {
            if (!isset($parsedRows[$aid])) {
                $pdo->prepare("DELETE FROM product_attribute_values WHERE product_id = :pid AND attribute_id = :aid")
                    ->execute([':pid' => $productId, ':aid' => $aid]);
            }
        }

        $up = $pdo->prepare("
            INSERT INTO product_attribute_values (product_id, attribute_id, value_text, value_number, value_json)
            VALUES (:pid, :aid, :vt, :vn, :vj)
            ON DUPLICATE KEY UPDATE
                value_text = VALUES(value_text),
                value_number = VALUES(value_number),
                value_json = VALUES(value_json),
                updated_at = NOW()
        ");
        foreach ($parsedRows as $aid => $r) {
            $up->execute([
                ':pid' => $productId,
                ':aid' => $aid,
                ':vt'  => $r['value_text'],
                ':vn'  => $r['value_number'],
                ':vj'  => $r['value_json'],
            ]);
        }
    }

    private static function isEmptyAttrValue($raw, string $dtype): bool
    {
        if ($raw === null) {
            return true;
        }
        if ($dtype === 'boolean') {
            return $raw === '';
        }
        if (is_array($raw)) {
            if (isset($raw['values']) && is_array($raw['values'])) {
                $raw = $raw['values'];
            }
            foreach ($raw as $v) {
                if (!self::isEmptyAttrValue($v, 'text')) {
                    return false;
                }
            }
            return true;
        }
        return trim((string)$raw) === '';
    }

    /**
     * Kiểm tra hợp lệ giá trị của một thuộc tính theo data_type và danh sách lựa chọn.
     */
    public static function normalizeAndValidateAttrValue(array $schema, $raw): array
    {
        $name = (string)$schema['name'];
        $dtype = (string)$schema['data_type'];
        $options = $schema['options'] ?? [];
        $optByVal = [];
        $optByLbl = [];
        foreach ($options as $opt) {
            $optByVal[mb_strtolower((string)$opt['option_value'], 'UTF-8')] = $opt;
            $optByLbl[mb_strtolower((string)$opt['option_label'], 'UTF-8')] = $opt;
        }

        switch ($dtype) {
            case 'number':
            case 'decimal':
                if (is_array($raw)) {
                    throw new InvalidArgumentException("Giá trị thuộc tính \"{$name}\" phải là số.");
                }
                $clean = str_replace([',', ' '], '', trim((string)$raw));
                if (!is_numeric($clean)) {
                    throw new InvalidArgumentException("Thuộc tính \"{$name}\" yêu cầu giá trị số hợp lệ.");
                }
                $num = $dtype === 'number' ? (int)round((float)$clean) : round((float)$clean, 2);
                if ($num < 0) {
                    throw new InvalidArgumentException("Thuộc tính \"{$name}\" không được âm.");
                }
                $unit = !empty($schema['unit']) ? (' ' . $schema['unit']) : '';
                return [
                    'value_text'   => ($dtype === 'number' ? (string)$num : rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.')) . $unit,
                    'value_number' => $num,
                    'value_json'   => null,
                ];

            case 'boolean':
                $bool = in_array(mb_strtolower(trim((string)$raw), 'UTF-8'), ['1', 'true', 'yes', 'có', 'co'], true) || $raw === 1 || $raw === true;
                return [
                    'value_text'   => $bool ? 'Có' : 'Không',
                    'value_number' => $bool ? 1 : 0,
                    'value_json'   => null,
                ];

            case 'select':
                $str = trim(is_array($raw) ? (string)reset($raw) : (string)$raw);
                if (!empty($options)) {
                    $lk = mb_strtolower($str, 'UTF-8');
                    $matched = $optByVal[$lk] ?? $optByLbl[$lk] ?? null;
                    if (!$matched) {
                        throw new InvalidArgumentException("Lựa chọn \"{$str}\" không nằm trong danh sách hợp lệ của \"{$name}\".");
                    }
                    return [
                        'value_text'   => (string)$matched['option_label'],
                        'value_number' => is_numeric($matched['option_value']) ? (float)$matched['option_value'] : null,
                        'value_json'   => json_encode(['value' => $matched['option_value'], 'label' => $matched['option_label']], JSON_UNESCAPED_UNICODE),
                    ];
                }
                return [
                    'value_text'   => sanitize_string($str, 255),
                    'value_number' => null,
                    'value_json'   => null,
                ];

            case 'multi_select':
                $displayOverride = null;
                $items = [];
                if (is_array($raw)) {
                    if (isset($raw['values']) && is_array($raw['values'])) {
                        $items = $raw['values'];
                        $displayOverride = isset($raw['display_text']) ? trim((string)$raw['display_text']) : null;
                    } else {
                        $items = $raw;
                    }
                } else {
                    $decoded = json_decode((string)$raw, true);
                    if (is_array($decoded)) {
                        $items = $decoded['values'] ?? $decoded;
                        $displayOverride = $decoded['display_text'] ?? null;
                    } else {
                        $items = array_map('trim', explode(',', (string)$raw));
                    }
                }

                $selectedVals = [];
                $selectedLabels = [];
                foreach ($items as $it) {
                    $s = trim((string)$it);
                    if ($s === '') continue;
                    if (!empty($options)) {
                        $lk = mb_strtolower($s, 'UTF-8');
                        $matched = $optByVal[$lk] ?? $optByLbl[$lk] ?? null;
                        if (!$matched) {
                            throw new InvalidArgumentException("Lựa chọn \"{$s}\" không hợp lệ cho thuộc tính \"{$name}\".");
                        }
                        if (!in_array($matched['option_value'], $selectedVals, true)) {
                            $selectedVals[] = (string)$matched['option_value'];
                            $selectedLabels[] = (string)$matched['option_label'];
                        }
                    } else {
                        if (!in_array($s, $selectedVals, true)) {
                            $selectedVals[] = $s;
                            $selectedLabels[] = $s;
                        }
                    }
                }
                if (empty($selectedVals)) {
                    throw new InvalidArgumentException("Thuộc tính \"{$name}\" chưa có lựa chọn hợp lệ.");
                }
                $display = $displayOverride ?: implode(', ', $selectedLabels);
                return [
                    'value_text'   => sanitize_string($display, 500),
                    'value_number' => null,
                    'value_json'   => json_encode($selectedVals, JSON_UNESCAPED_UNICODE),
                ];

            case 'dimension':
                if (is_array($raw)) {
                    $parts = [];
                    $cleanDim = [];
                    foreach (['height' => 'Cao', 'width' => 'Rộng', 'length' => 'Dài', 'diameter' => 'ĐK'] as $k => $lbl) {
                        if (isset($raw[$k]) && $raw[$k] !== '' && $raw[$k] !== null) {
                            if (!is_numeric($raw[$k]) || (float)$raw[$k] < 0) {
                                throw new InvalidArgumentException("Kích thước {$lbl} của \"{$name}\" phải là số không âm.");
                            }
                            $v = round((float)$raw[$k], 1);
                            $cleanDim[$k] = $v;
                            $parts[] = "{$lbl} " . rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . 'cm';
                        }
                    }
                    $label = trim((string)($raw['label'] ?? ''));
                    if ($label === '' && !empty($parts)) {
                        $label = implode(' x ', $parts);
                    }
                    $cleanDim['label'] = $label;
                    return [
                        'value_text'   => sanitize_string($label, 200),
                        'value_number' => $cleanDim['height'] ?? ($cleanDim['diameter'] ?? null),
                        'value_json'   => json_encode($cleanDim, JSON_UNESCAPED_UNICODE),
                    ];
                }
                $strDim = sanitize_string((string)$raw, 200);
                return [
                    'value_text'   => $strDim,
                    'value_number' => null,
                    'value_json'   => json_encode(['label' => $strDim], JSON_UNESCAPED_UNICODE),
                ];

            case 'date':
                $dStr = trim((string)$raw);
                $ts = strtotime($dStr);
                if ($ts === false) {
                    throw new InvalidArgumentException("Thuộc tính ngày \"{$name}\" không hợp lệ.");
                }
                $iso = date('Y-m-d', $ts);
                return [
                    'value_text'   => $iso,
                    'value_number' => null,
                    'value_json'   => null,
                ];

            case 'image':
                $img = trim((string)$raw);
                if (!self::isSafeImageUrl($img)) {
                    throw new InvalidArgumentException("Đường dẫn ảnh thuộc tính \"{$name}\" không hợp lệ.");
                }
                return [
                    'value_text'   => sanitize_string($img, 500),
                    'value_number' => null,
                    'value_json'   => null,
                ];

            case 'textarea':
                return [
                    'value_text'   => trim((string)$raw),
                    'value_number' => null,
                    'value_json'   => null,
                ];

            default: // text
                return [
                    'value_text'   => sanitize_string((string)$raw, 500),
                    'value_number' => null,
                    'value_json'   => null,
                ];
        }
    }

    /**
     * Xem trước tác động trước khi xác nhận chuyển đổi product_type_id của sản phẩm.
     */
    public static function previewTypeChange(PDO $pdo, int $productId, int $newTypeId): array
    {
        $curStmt = $pdo->prepare("
            SELECT pav.attribute_id, a.code, a.name, pav.value_text, pav.value_number, pav.value_json
            FROM product_attribute_values pav
            INNER JOIN attributes a ON a.id = pav.attribute_id
            WHERE pav.product_id = :pid
        ");
        $curStmt->execute([':pid' => $productId]);
        $existing = $curStmt->fetchAll(PDO::FETCH_ASSOC);

        $targetAttrs = self::getAttributesForType($pdo, $newTypeId, false);
        $targetById = [];
        foreach ($targetAttrs as $ta) {
            $targetById[(int)$ta['id']] = $ta;
        }

        $kept = [];
        $dropped = [];
        $existingMap = [];
        foreach ($existing as $ex) {
            $aid = (int)$ex['attribute_id'];
            $existingMap[$aid] = $ex;
            if (isset($targetById[$aid])) {
                $kept[] = ['attribute_id' => $aid, 'code' => $ex['code'], 'name' => $ex['name'], 'value' => $ex['value_text']];
            } else {
                $dropped[] = ['attribute_id' => $aid, 'code' => $ex['code'], 'name' => $ex['name'], 'value' => $ex['value_text']];
            }
        }

        $missingRequired = [];
        foreach ($targetAttrs as $ta) {
            if ((int)$ta['is_required'] === 1 && !isset($existingMap[(int)$ta['id']])) {
                $missingRequired[] = ['attribute_id' => (int)$ta['id'], 'code' => $ta['code'], 'name' => $ta['name']];
            }
        }

        return [
            'has_existing_data' => !empty($existing),
            'compatible_count'  => count($kept),
            'dropped_count'     => count($dropped),
            'compatible'        => $kept,
            'incompatible'      => $dropped,
            'missing_required'  => $missingRequired,
        ];
    }

    /**
     * Đồng bộ bảng product_images và đảm bảo luôn có đúng 1 ảnh đại diện chính.
     */
    public static function syncProductImages(PDO $pdo, int $productId, array $imagesInput, string $fallbackThumbnail = ''): string
    {
        $cleanList = [];
        foreach ($imagesInput as $idx => $item) {
            $url = is_array($item) ? trim((string)($item['image_path'] ?? $item['url'] ?? '')) : trim((string)$item);
            if ($url === '') continue;
            if (!self::isSafeImageUrl($url)) {
                throw new InvalidArgumentException("Đường dẫn ảnh không hợp lệ: {$url}");
            }
            $cleanList[] = [
                'image_path' => sanitize_string($url, 500),
                'alt_text'   => is_array($item) ? sanitize_string($item['alt_text'] ?? '', 255) : '',
                'is_primary' => is_array($item) && !empty($item['is_primary']) ? 1 : 0,
                'sort_order' => is_array($item) && isset($item['sort_order']) ? (int)$item['sort_order'] : ($idx + 1),
                'variant_id' => is_array($item) && !empty($item['variant_id']) ? (int)$item['variant_id'] : null,
            ];
        }

        if (empty($cleanList) && trim($fallbackThumbnail) !== '') {
            if (!self::isSafeImageUrl($fallbackThumbnail)) {
                throw new InvalidArgumentException('Đường dẫn ảnh đại diện không hợp lệ.');
            }
            $cleanList[] = [
                'image_path' => sanitize_string($fallbackThumbnail, 500),
                'alt_text'   => '',
                'is_primary' => 1,
                'sort_order' => 1,
                'variant_id' => null,
            ];
        }

        if (empty($cleanList)) {
            throw new InvalidArgumentException('Sản phẩm phải có ít nhất 1 hình ảnh đại diện.');
        }

        // Đảm bảo chỉ có duy nhất 1 ảnh chính (is_primary = 1)
        $primaryIdx = 0;
        foreach ($cleanList as $i => $img) {
            if ($img['is_primary'] === 1) {
                $primaryIdx = $i;
                break;
            }
        }
        foreach ($cleanList as $i => &$img) {
            $img['is_primary'] = ($i === $primaryIdx) ? 1 : 0;
            $img['sort_order'] = $i + 1;
        }
        unset($img);

        $pdo->prepare("DELETE FROM product_images WHERE product_id = :pid")->execute([':pid' => $productId]);
        $ins = $pdo->prepare("
            INSERT INTO product_images (product_id, variant_id, image_path, alt_text, is_primary, sort_order)
            VALUES (:pid, :vid, :path, :alt, :prim, :sort)
        ");
        $galleryUrls = [];
        $primaryUrl = $cleanList[0]['image_path'];

        foreach ($cleanList as $img) {
            $ins->execute([
                ':pid'  => $productId,
                ':vid'  => $img['variant_id'],
                ':path' => $img['image_path'],
                ':alt'  => $img['alt_text'] !== '' ? $img['alt_text'] : null,
                ':prim' => $img['is_primary'],
                ':sort' => $img['sort_order'],
            ]);
            if ($img['is_primary'] === 1) {
                $primaryUrl = $img['image_path'];
            } else {
                $galleryUrls[] = $img['image_path'];
            }
        }

        // Đồng bộ lại hai cột products.thumbnail & products.gallery
        $pdo->prepare("UPDATE products SET thumbnail = :thumb, gallery = :gal WHERE id = :pid")
            ->execute([
                ':thumb' => $primaryUrl,
                ':gal'   => !empty($galleryUrls) ? json_encode($galleryUrls, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                ':pid'   => $productId,
            ]);

        return $primaryUrl;
    }

    /**
     * Đồng bộ biến thể an toàn: cập nhật theo ID, chặn xóa biến thể đã có đơn hàng,
     * kiểm tra trùng SKU, giá/tồn kho không âm và trùng tên phiên bản.
     */
    public static function syncProductVariants(PDO $pdo, int $productId, array $variantsInput): void
    {
        $existingStmt = $pdo->prepare("SELECT id FROM product_variants WHERE product_id = :pid");
        $existingStmt->execute([':pid' => $productId]);
        $existingIds = array_map('intval', $existingStmt->fetchAll(PDO::FETCH_COLUMN));

        $keptIds = [];
        $seenSkus = [];
        $seenNames = [];

        foreach ($variantsInput as $idx => $v) {
            $vid = isset($v['id']) && (int)$v['id'] > 0 ? (int)$v['id'] : 0;
            $vName = sanitize_string($v['variant_name'] ?? '', 150);
            $vSku = strtoupper(sanitize_string($v['sku'] ?? '', 60));
            $price = isset($v['price']) ? (float)$v['price'] : -1.0;
            $origPrice = isset($v['original_price']) && $v['original_price'] !== '' && $v['original_price'] !== null ? (float)$v['original_price'] : null;
            $costPrice = isset($v['cost_price']) && $v['cost_price'] !== '' ? (float)$v['cost_price'] : 0.0;
            $stock = isset($v['stock_quantity']) ? (int)$v['stock_quantity'] : 0;
            $status = in_array($v['status'] ?? 'active', ['active', 'inactive'], true) ? (string)$v['status'] : 'active';
            $attrsJson = null;
            if (!empty($v['attributes_json'])) {
                $attrsJson = is_array($v['attributes_json'])
                    ? json_encode($v['attributes_json'], JSON_UNESCAPED_UNICODE)
                    : (string)$v['attributes_json'];
            }

            if ($vName === '' || $vSku === '') {
                throw new InvalidArgumentException("Biến thể thứ " . ($idx + 1) . " thiếu tên biến thể hoặc mã SKU.");
            }
            if ($price < 0 || $costPrice < 0 || ($origPrice !== null && $origPrice < 0)) {
                throw new InvalidArgumentException("Giá biến thể \"{$vName}\" không được âm.");
            }
            if ($stock < 0) {
                throw new InvalidArgumentException("Tồn kho biến thể \"{$vName}\" không được âm.");
            }
            if (isset($seenSkus[$vSku])) {
                throw new InvalidArgumentException("SKU biến thể \"{$vSku}\" bị trùng trong cùng sản phẩm.");
            }
            $seenSkus[$vSku] = true;

            $nameKey = mb_strtolower($vName, 'UTF-8');
            if (isset($seenNames[$nameKey])) {
                throw new InvalidArgumentException("Tên/tổ hợp biến thể \"{$vName}\" bị trùng.");
            }
            $seenNames[$nameKey] = true;

            // Kiểm tra trùng SKU trên cả product_variants và products.sku
            $chkVarSku = $pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE UPPER(sku) = :sku AND id != :vid");
            $chkVarSku->execute([':sku' => $vSku, ':vid' => $vid]);
            $chkProdSku = $pdo->prepare("SELECT COUNT(*) FROM products WHERE UPPER(sku) = :sku AND id != :pid");
            $chkProdSku->execute([':sku' => $vSku, ':pid' => $productId]);
            if ((int)$chkVarSku->fetchColumn() > 0 || (int)$chkProdSku->fetchColumn() > 0) {
                throw new InvalidArgumentException("Mã SKU biến thể \"{$vSku}\" đã tồn tại trong hệ thống.");
            }

            if ($vid > 0 && in_array($vid, $existingIds, true)) {
                $up = $pdo->prepare("
                    UPDATE product_variants
                    SET sku = :sku, variant_name = :vname, attributes_json = :ajson,
                        price = :price, original_price = :oprice, cost_price = :cprice,
                        stock_quantity = :stock, status = :st, sort_order = :sort, updated_at = NOW()
                    WHERE id = :id AND product_id = :pid
                ");
                $up->execute([
                    ':sku'    => $vSku,
                    ':vname'  => $vName,
                    ':ajson'  => $attrsJson,
                    ':price'  => $price,
                    ':oprice' => $origPrice,
                    ':cprice' => $costPrice,
                    ':stock'  => $stock,
                    ':st'     => $status,
                    ':sort'   => $idx + 1,
                    ':id'     => $vid,
                    ':pid'    => $productId,
                ]);
                $keptIds[] = $vid;
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO product_variants (product_id, sku, variant_name, attributes_json, price, original_price, cost_price, stock_quantity, reserved_quantity, status, sort_order)
                    VALUES (:pid, :sku, :vname, :ajson, :price, :oprice, :cprice, :stock, 0, :st, :sort)
                ");
                $ins->execute([
                    ':pid'    => $productId,
                    ':sku'    => $vSku,
                    ':vname'  => $vName,
                    ':ajson'  => $attrsJson,
                    ':price'  => $price,
                    ':oprice' => $origPrice,
                    ':cprice' => $costPrice,
                    ':stock'  => $stock,
                    ':st'     => $status,
                    ':sort'   => $idx + 1,
                ]);
                $keptIds[] = (int)$pdo->lastInsertId();
            }
        }

        $removedIds = array_diff($existingIds, $keptIds);
        foreach ($removedIds as $rid) {
            $ordChk = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE variant_id = :vid");
            $ordChk->execute([':vid' => $rid]);
            if ((int)$ordChk->fetchColumn() > 0) {
                throw new InvalidArgumentException("Không thể xóa biến thể #{$rid} vì đã có đơn hàng cũ tham chiếu. Hãy chuyển trạng thái sang 'Ngừng bán (inactive)' để bảo toàn hóa đơn.", 409);
            }
            $pdo->prepare("DELETE FROM product_variants WHERE id = :vid AND product_id = :pid")->execute([':vid' => $rid, ':pid' => $productId]);
        }

        $cntActive = 0;
        if (!empty($keptIds)) {
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id = :pid AND status = 'active'");
            $cntStmt->execute([':pid' => $productId]);
            $cntActive = (int)$cntStmt->fetchColumn();
        }
        $pdo->prepare("UPDATE products SET has_variants = :hv WHERE id = :pid")
            ->execute([':hv' => $cntActive > 0 ? 1 : 0, ':pid' => $productId]);
    }

    /**
     * Đồng bộ thành phần Combo có cấu trúc: chặn tự chứa chính mình & sản phẩm/biến thể không hợp lệ.
     */
    public static function syncComboItems(PDO $pdo, int $comboProductId, array $itemsInput): void
    {
        $seen = [];
        $cleanRows = [];

        foreach ($itemsInput as $idx => $it) {
            $compProdId = !empty($it['component_product_id']) ? (int)$it['component_product_id'] : null;
            $compVarId = !empty($it['component_variant_id']) ? (int)$it['component_variant_id'] : null;
            $compName = sanitize_string($it['component_name'] ?? '', 200);
            $qty = isset($it['quantity']) ? (float)$it['quantity'] : 1.0;
            $unit = sanitize_string($it['unit'] ?? '', 50);
            $notes = sanitize_string($it['notes'] ?? '', 255);

            if ($compProdId === null && $compName === '') {
                continue;
            }
            if ($qty <= 0) {
                throw new InvalidArgumentException('Số lượng thành phần trong combo phải lớn hơn 0.');
            }
            if ($compProdId !== null) {
                if ($compProdId === $comboProductId) {
                    throw new InvalidArgumentException('Sản phẩm combo không được chứa chính nó làm thành phần.');
                }
                $pChk = $pdo->prepare("SELECT id, name, is_active FROM products WHERE id = :id LIMIT 1");
                $pChk->execute([':id' => $compProdId]);
                $compProd = $pChk->fetch(PDO::FETCH_ASSOC);
                if (!$compProd || (int)$compProd['is_active'] !== 1) {
                    throw new InvalidArgumentException("Sản phẩm thành phần #{$compProdId} không tồn tại hoặc đang ngừng bán.");
                }
                if ($compName === '') {
                    $compName = (string)$compProd['name'];
                }
                if ($compVarId !== null) {
                    $vChk = $pdo->prepare("SELECT id, variant_name, status FROM product_variants WHERE id = :vid AND product_id = :pid LIMIT 1");
                    $vChk->execute([':vid' => $compVarId, ':pid' => $compProdId]);
                    $compVar = $vChk->fetch(PDO::FETCH_ASSOC);
                    if (!$compVar || $compVar['status'] !== 'active') {
                        throw new InvalidArgumentException("Biến thể thành phần #{$compVarId} không hợp lệ hoặc đã ngừng bán.");
                    }
                }
                $dupKey = 'p:' . $compProdId . ':' . ($compVarId ?? 0);
            } else {
                $dupKey = 'n:' . mb_strtolower($compName, 'UTF-8');
            }

            if (isset($seen[$dupKey])) {
                throw new InvalidArgumentException("Thành phần \"{$compName}\" bị lặp trong danh sách combo.");
            }
            $seen[$dupKey] = true;

            $cleanRows[] = [
                'component_product_id' => $compProdId,
                'component_variant_id' => $compVarId,
                'component_name'       => $compName,
                'quantity'             => round($qty, 2),
                'unit'                 => $unit !== '' ? $unit : null,
                'notes'                => $notes !== '' ? $notes : null,
                'sort_order'           => $idx + 1,
            ];
        }

        $pdo->prepare("DELETE FROM product_combo_items WHERE combo_product_id = :cid")->execute([':cid' => $comboProductId]);
        $ins = $pdo->prepare("
            INSERT INTO product_combo_items (combo_product_id, component_product_id, component_variant_id, component_name, quantity, unit, notes, sort_order)
            VALUES (:cid, :cpid, :cvid, :cname, :qty, :unit, :notes, :sort)
        ");
        foreach ($cleanRows as $r) {
            $ins->execute([
                ':cid'   => $comboProductId,
                ':cpid'  => $r['component_product_id'],
                ':cvid'  => $r['component_variant_id'],
                ':cname' => $r['component_name'],
                ':qty'   => $r['quantity'],
                ':unit'  => $r['unit'],
                ':notes' => $r['notes'],
                ':sort'  => $r['sort_order'],
            ]);
        }
    }

    /**
     * Gắn thêm thông tin loại SP, giá trị thuộc tính, biến thể, ảnh và thành phần combo vào danh sách sản phẩm.
     */
    public static function hydrateProducts(PDO $pdo, array &$products, bool $includeInternal = false): void
    {
        if (empty($products)) {
            return;
        }
        $pids = array_values(array_unique(array_map(fn($p) => (int)$p['id'], $products)));
        $ph = implode(',', array_fill(0, count($pids), '?'));

        // 1. Bảng tra cứu Loại sản phẩm
        $typesById = [];
        foreach ($pdo->query("SELECT id, name, code, slug, icon, status FROM product_types")->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $t['id'] = (int)$t['id'];
            $typesById[$t['id']] = $t;
        }

        // 2. Giá trị thuộc tính động gắn đúng theo product_type_id của sản phẩm
        $attrSql = "
            SELECT pav.product_id, pav.attribute_id, a.code, a.name, a.data_type, a.unit,
                   pav.value_text, pav.value_number, pav.value_json,
                   COALESCE(pta.is_visible, 1) AS is_visible,
                   COALESCE(pta.is_required, 0) AS is_required,
                   COALESCE(pta.sort_order, 99) AS sort_order
            FROM product_attribute_values pav
            INNER JOIN products p ON p.id = pav.product_id
            INNER JOIN attributes a ON a.id = pav.attribute_id AND a.is_active = 1
            INNER JOIN product_type_attributes pta ON pta.product_type_id = p.product_type_id AND pta.attribute_id = a.id
            WHERE pav.product_id IN ({$ph})
            ORDER BY pta.sort_order ASC, a.id ASC
        ";
        $attrStmt = $pdo->prepare($attrSql);
        $attrStmt->execute($pids);
        $attrsByProd = [];
        $attrMapByProd = [];
        foreach ($attrStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pid = (int)$row['product_id'];
            $isVis = (int)$row['is_visible'] === 1;
            if (!$includeInternal && !$isVis) {
                continue;
            }
            $valJson = !empty($row['value_json']) ? json_decode((string)$row['value_json'], true) : null;
            $item = [
                'attribute_id' => (int)$row['attribute_id'],
                'code'         => $row['code'],
                'name'         => $row['name'],
                'data_type'    => $row['data_type'],
                'unit'         => $row['unit'],
                'value_text'   => $row['value_text'],
                'value_number' => $row['value_number'] !== null ? (float)$row['value_number'] : null,
                'value_json'   => $valJson,
                'is_required'  => (int)$row['is_required'],
                'is_visible'   => (int)$row['is_visible'],
            ];
            $attrsByProd[$pid][] = $item;
            $attrMapByProd[$pid][$row['code']] = $item;
        }

        // 3. Biến thể sản phẩm
        $varWhere = $includeInternal ? '' : "AND status = 'active'";
        $varStmt = $pdo->prepare("
            SELECT id, product_id, sku, variant_name, attributes_json, price, original_price, cost_price,
                   stock_quantity, reserved_quantity, status, sort_order
            FROM product_variants
            WHERE product_id IN ({$ph}) {$varWhere}
            ORDER BY sort_order ASC, id ASC
        ");
        $varStmt->execute($pids);
        $varsByProd = [];
        foreach ($varStmt->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $pid = (int)$v['product_id'];
            $v['id'] = (int)$v['id'];
            $v['product_id'] = $pid;
            $v['price'] = (float)$v['price'];
            $v['original_price'] = $v['original_price'] !== null ? (float)$v['original_price'] : null;
            $v['stock_quantity'] = (int)$v['stock_quantity'];
            $v['reserved_quantity'] = (int)$v['reserved_quantity'];
            $v['available_stock'] = max(0, $v['stock_quantity'] - $v['reserved_quantity']);
            $v['attributes_json'] = !empty($v['attributes_json']) ? json_decode((string)$v['attributes_json'], true) : null;
            if (!$includeInternal) {
                unset($v['cost_price']);
            } else {
                $v['cost_price'] = (float)$v['cost_price'];
            }
            $varsByProd[$pid][] = $v;
        }

        // 4. Thư viện hình ảnh
        $imgStmt = $pdo->prepare("
            SELECT id, product_id, variant_id, image_path, thumbnail_path, alt_text, image_type,
                   is_primary, sort_order, source_url, source_platform, author, license_info,
                   license_verified, width, height, file_size, mime_type, file_hash
            FROM product_images
            WHERE product_id IN ({$ph})
            ORDER BY is_primary DESC, sort_order ASC, id ASC
        ");
        $imgStmt->execute($pids);
        $imgsByProd = [];
        foreach ($imgStmt->fetchAll(PDO::FETCH_ASSOC) as $img) {
            $pid = (int)$img['product_id'];
            $img['id'] = (int)$img['id'];
            $img['variant_id'] = $img['variant_id'] !== null ? (int)$img['variant_id'] : null;
            $img['is_primary'] = (int)$img['is_primary'];
            $img['sort_order'] = (int)$img['sort_order'];
            $img['license_verified'] = (int)($img['license_verified'] ?? 0);
            $img['width'] = $img['width'] !== null ? (int)$img['width'] : null;
            $img['height'] = $img['height'] !== null ? (int)$img['height'] : null;
            $img['file_size'] = $img['file_size'] !== null ? (int)$img['file_size'] : null;
            $img['thumbnail_path'] = $img['thumbnail_path'] ?: $img['image_path'];
            $imgsByProd[$pid][] = $img;
        }

        // 5. Thành phần Combo
        $cmbStmt = $pdo->prepare("
            SELECT pci.*, p.name AS linked_product_name, p.sku AS linked_product_sku,
                   p.thumbnail AS linked_thumbnail, p.stock_quantity AS linked_stock,
                   p.reserved_quantity AS linked_reserved, p.is_active AS linked_active,
                   pv.variant_name AS linked_variant_name, pv.stock_quantity AS linked_var_stock,
                   pv.reserved_quantity AS linked_var_reserved, pv.status AS linked_var_status
            FROM product_combo_items pci
            LEFT JOIN products p ON p.id = pci.component_product_id
            LEFT JOIN product_variants pv ON pv.id = pci.component_variant_id
            WHERE pci.combo_product_id IN ({$ph})
            ORDER BY pci.sort_order ASC, pci.id ASC
        ");
        $cmbStmt->execute($pids);
        $cmbByProd = [];
        foreach ($cmbStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $pid = (int)$c['combo_product_id'];
            $c['id'] = (int)$c['id'];
            $c['component_product_id'] = $c['component_product_id'] !== null ? (int)$c['component_product_id'] : null;
            $c['component_variant_id'] = $c['component_variant_id'] !== null ? (int)$c['component_variant_id'] : null;
            $c['quantity'] = (float)$c['quantity'];
            $cmbByProd[$pid][] = $c;
        }

        foreach ($products as &$p) {
            $pid = (int)$p['id'];
            $tid = isset($p['product_type_id']) && $p['product_type_id'] !== null ? (int)$p['product_type_id'] : null;
            $tInfo = $tid && isset($typesById[$tid]) ? $typesById[$tid] : null;

            $p['product_type_id'] = $tid;
            $p['product_type_code'] = $tInfo['code'] ?? null;
            $p['product_type_name'] = $tInfo['name'] ?? null;
            $p['product_type_slug'] = $tInfo['slug'] ?? null;
            $p['product_type_icon'] = $tInfo['icon'] ?? 'ph-flower-lotus';

            $p['visible_attributes'] = $attrsByProd[$pid] ?? [];
            $p['attribute_map'] = $attrMapByProd[$pid] ?? [];
            $p['variants'] = $varsByProd[$pid] ?? [];
            $p['images'] = $imgsByProd[$pid] ?? [];
            if (empty($p['images']) && !empty($p['thumbnail'] ?? $p['image'] ?? '')) {
                $p['images'] = [[
                    'id' => 0,
                    'product_id' => $pid,
                    'variant_id' => null,
                    'image_path' => $p['thumbnail'] ?? $p['image'],
                    'alt_text' => $p['name'] ?? '',
                    'is_primary' => 1,
                    'sort_order' => 1,
                ]];
            }
            $p['combo_items'] = $cmbByProd[$pid] ?? [];

            $reserved = (int)($p['reserved_quantity'] ?? 0);
            $baseAvail = max(0, (int)($p['stock_quantity'] ?? 0) - $reserved);

            if (!empty($p['variants'])) {
                $varTotalAvail = 0;
                $minP = null;
                $maxP = null;
                foreach ($p['variants'] as $v) {
                    $varTotalAvail += $v['available_stock'];
                    $minP = $minP === null ? $v['price'] : min($minP, $v['price']);
                    $maxP = $maxP === null ? $v['price'] : max($maxP, $v['price']);
                }
                $p['available_stock'] = $varTotalAvail;
                $p['price_min'] = $minP;
                $p['price_max'] = $maxP;
            } else {
                $p['available_stock'] = $baseAvail;
                $p['price_min'] = (float)$p['price'];
                $p['price_max'] = (float)$p['price'];
            }

            // Giới hạn tồn kho khả dụng của Combo theo tồn kho thành phần liên kết (nếu có)
            if (($p['product_type_code'] ?? '') === 'combo' && !empty($p['combo_items'])) {
                foreach ($p['combo_items'] as $ci) {
                    if ($ci['component_product_id'] !== null && $ci['quantity'] > 0) {
                        if ($ci['component_variant_id'] !== null) {
                            if (($ci['linked_var_status'] ?? 'inactive') !== 'active') {
                                $p['available_stock'] = 0;
                                break;
                            }
                            $compAvail = max(0, (int)$ci['linked_var_stock'] - (int)$ci['linked_var_reserved']);
                        } else {
                            if ((int)($ci['linked_active'] ?? 0) !== 1) {
                                $p['available_stock'] = 0;
                                break;
                            }
                            $compAvail = max(0, (int)$ci['linked_stock'] - (int)$ci['linked_reserved']);
                        }
                        $maxComboUnits = (int)floor($compAvail / max(1, (float)$ci['quantity']));
                        $p['available_stock'] = min($p['available_stock'], $maxComboUnits);
                    }
                }
            }

            if (!$includeInternal) {
                unset($p['cost_price'], $p['internal_note']);
            }
        }
        unset($p);
    }

    /**
     * Kiểm tra đường dẫn / URL ảnh nằm trong danh sách an toàn (HTTP/HTTPS hoặc uploads/img/assets cục bộ).
     */
    public static function isSafeImageUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || strpos($url, '..') !== false) {
            return false;
        }
        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false;
        }
        return (bool)preg_match('#^(uploads|img|images|assets)/[a-zA-Z0-9_./-]+$#', $url);
    }

    /**
     * Xử lý lưu tệp ảnh tải lên an toàn mà không cần thư viện PHP GD.
     */
    public static function uploadImageFile(array $file, string $subDir = 'products'): string
    {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Tệp tải lên bị lỗi hoặc quá kích thước cho phép của máy chủ.');
        }
        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('Kích thước mỗi ảnh không được vượt quá 5MB.');
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath) && !is_file($tmpPath)) {
            throw new InvalidArgumentException('Không tìm thấy tệp ảnh hợp lệ để xử lý.');
        }

        $origName = (string)($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($ext, $allowedExt, true)) {
            throw new InvalidArgumentException('Định dạng ảnh không hợp lệ (chỉ chấp nhận JPG, JPEG, PNG, WEBP, GIF).');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmpPath);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mime, $allowedMimes, true)) {
            throw new InvalidArgumentException("Nội dung tệp không phải hình ảnh hợp lệ ({$mime}).");
        }

        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false) {
            throw new InvalidArgumentException('Tệp ảnh bị hỏng hoặc không thể đọc thông số kích thước.');
        }

        $cleanSub = preg_replace('/[^a-z0-9_-]/i', '', $subDir) ?: 'products';
        $targetDir = __DIR__ . '/../../uploads/' . $cleanSub . '/';
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $htaccessPath = $targetDir . '.htaccess';
        if (!file_exists($htaccessPath)) {
            @file_put_contents($htaccessPath, "<FilesMatch \"\\.(php|phtml|php3|php4|php5|phps|phar|sh|pl|cgi)$\">\nOrder Deny,Allow\nDeny from all\n</FilesMatch>\nOptions -ExecCGI\n");
        }

        $safeExt = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : ($mime === 'image/gif' ? 'gif' : 'jpg'));
        $filename = date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $safeExt;
        $destPath = $targetDir . $filename;

        $moved = is_uploaded_file($tmpPath) ? move_uploaded_file($tmpPath, $destPath) : copy($tmpPath, $destPath);
        if (!$moved) {
            throw new RuntimeException('Không thể lưu tệp ảnh lên máy chủ.');
        }

        return 'uploads/' . $cleanSub . '/' . $filename;
    }

    /**
     * Đồng bộ ngược các thuộc tính động chính sang cột cũ của bảng products để AI Chatbot và truy vấn đơn hàng luôn khớp.
     */
    public static function syncLegacyMirrorColumns(PDO $pdo, int $productId, int $typeId): void
    {
        $tCodeStmt = $pdo->prepare("SELECT code FROM product_types WHERE id = :tid LIMIT 1");
        $tCodeStmt->execute([':tid' => $typeId]);
        $tCode = (string)($tCodeStmt->fetchColumn() ?: 'bouquet');
        $legacyForm = self::FORM_TO_TYPE_MAP[$tCode] ?? 'bo';

        $vals = [];
        $vStmt = $pdo->prepare("
            SELECT a.code, pav.value_text, pav.value_number, pav.value_json
            FROM product_attribute_values pav
            INNER JOIN attributes a ON a.id = pav.attribute_id
            WHERE pav.product_id = :pid
        ");
        $vStmt->execute([':pid' => $productId]);
        foreach ($vStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $vals[$r['code']] = $r;
        }

        $updates = ['product_form = :pform'];
        $params = [':pform' => $legacyForm, ':pid' => $productId];

        $pf = $vals['primary_flower']['value_text'] ?? ($vals['flower_type']['value_text'] ?? ($vals['orchid_variety']['value_text'] ?? null));
        if ($pf !== null) {
            $updates[] = 'primary_flower = :pf';
            $params[':pf'] = sanitize_string($pf, 150);
        }
        if (isset($vals['secondary_flower']['value_text'])) {
            $updates[] = 'secondary_flower = :sf';
            $params[':sf'] = sanitize_string($vals['secondary_flower']['value_text'], 150);
        }
        if (isset($vals['stem_count']['value_text'])) {
            $updates[] = 'stem_count = :sc';
            $params[':sc'] = sanitize_string($vals['stem_count']['value_text'], 50);
        }
        if (isset($vals['dominant_color'])) {
            $cJson = !empty($vals['dominant_color']['value_json']) ? json_decode((string)$vals['dominant_color']['value_json'], true) : null;
            if (!empty($cJson['value'])) {
                $updates[] = 'color = :clr';
                $params[':clr'] = sanitize_string((string)$cJson['value'], 50);
            }
            if (!empty($vals['dominant_color']['value_text'])) {
                $updates[] = 'color_name = :clr_n';
                $params[':clr_n'] = sanitize_string($vals['dominant_color']['value_text'], 100);
            }
        }
        $dim = $vals['dimensions']['value_text'] ?? ($vals['basket_size']['value_text'] ?? ($vals['box_size']['value_text'] ?? ($vals['card_size']['value_text'] ?? null)));
        if ($dim === null && isset($vals['overall_height_cm']['value_number'])) {
            $h = (int)$vals['overall_height_cm']['value_number'];
            $w = isset($vals['overall_width_cm']['value_number']) ? (int)$vals['overall_width_cm']['value_number'] : null;
            $dim = $w ? "Cao {$h}cm x Rộng {$w}cm" : "Cao {$h}cm";
        }
        if ($dim !== null) {
            $updates[] = 'size_dimensions = :dim';
            $params[':dim'] = sanitize_string($dim, 100);
        }
        $wrap = $vals['wrapping_material']['value_text'] ?? ($vals['basket_material']['value_text'] ?? ($vals['box_material']['value_text'] ?? ($vals['vase_material']['value_text'] ?? ($vals['pot_material']['value_text'] ?? null))));
        if ($wrap !== null) {
            $updates[] = 'wrapping_paper = :wrp';
            $params[':wrp'] = sanitize_string($wrap, 150);
        }

        $pdo->prepare("UPDATE products SET " . implode(', ', $updates) . " WHERE id = :pid")->execute($params);
    }
}
