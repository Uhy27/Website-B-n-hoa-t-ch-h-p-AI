<?php
declare(strict_types=1);

/**
 * GET /api/product_types.php
 * Trả về các Loại sản phẩm đang hoạt động kèm số lượng sản phẩm và CHỈ các bộ lọc thuộc tính
 * & giá trị lựa chọn thực sự đang có dữ liệu trong MySQL.
 */
require_once __DIR__ . '/../core/bootstrap.php';

api_only_method('GET');

try {
    $pdo = getDBConnection();
    $types = ProductService::getProductTypes($pdo, true);

    // Xây dựng chỉ mục dữ liệu thực tế để bộ lọc Client không hiện lựa chọn rỗng
    $activeVals = $pdo->query("
        SELECT p.product_type_id, pav.attribute_id, a.code AS attr_code, a.data_type,
               pav.value_text, pav.value_number, pav.value_json
        FROM product_attribute_values pav
        INNER JOIN products p ON p.id = pav.product_id AND p.is_active = 1
        INNER JOIN attributes a ON a.id = pav.attribute_id AND a.is_active = 1
        INNER JOIN product_type_attributes pta ON pta.product_type_id = p.product_type_id AND pta.attribute_id = a.id
        WHERE pta.is_filterable = 1 OR a.is_filterable = 1
    ")->fetchAll(PDO::FETCH_ASSOC);

    $usedValuesByTypeAttr = [];
    foreach ($activeVals as $v) {
        $tid = (int)$v['product_type_id'];
        $aid = (int)$v['attribute_id'];
        $dtype = (string)$v['data_type'];

        if ($dtype === 'multi_select') {
            $arr = !empty($v['value_json']) ? json_decode((string)$v['value_json'], true) : [];
            if (is_array($arr)) {
                foreach ($arr as $optVal) {
                    $usedValuesByTypeAttr[$tid][$aid][(string)$optVal] = true;
                }
            }
        } elseif ($dtype === 'select') {
            $j = !empty($v['value_json']) ? json_decode((string)$v['value_json'], true) : null;
            $val = is_array($j) && isset($j['value']) ? (string)$j['value'] : trim((string)$v['value_text']);
            if ($val !== '') {
                $usedValuesByTypeAttr[$tid][$aid][$val] = true;
            }
        } elseif (($v['data_type'] === 'number' || $v['data_type'] === 'decimal') && $v['value_number'] !== null) {
            $usedValuesByTypeAttr[$tid][$aid][(string)(float)$v['value_number']] = true;
        } elseif ($v['data_type'] === 'boolean' && $v['value_number'] !== null) {
            $usedValuesByTypeAttr[$tid][$aid][(string)(int)$v['value_number']] = true;
        } elseif ($v['value_text'] !== null && trim((string)$v['value_text']) !== '') {
            $usedValuesByTypeAttr[$tid][$aid][trim((string)$v['value_text'])] = true;
        }
    }

    foreach ($types as &$t) {
        $tid = (int)$t['id'];
        $filters = [];
        foreach ($t['attributes'] as $attr) {
            if ((int)$attr['is_filterable'] !== 1 || (int)$attr['is_visible'] !== 1) {
                continue;
            }
            $aid = (int)$attr['id'];
            $usedSet = $usedValuesByTypeAttr[$tid][$aid] ?? [];
            if (empty($usedSet)) {
                continue; // Không hiển thị bộ lọc khi chưa có dữ liệu thực tế
            }

            if (in_array($attr['data_type'], ['select', 'multi_select'], true)) {
                $opts = array_values(array_filter($attr['options'], fn($o) => isset($usedSet[$o['option_value']])));
                if (empty($opts)) continue;
                $attr['options'] = $opts;
            } elseif ($attr['data_type'] === 'boolean') {
                $opts = [];
                if (isset($usedSet['1'])) $opts[] = ['option_value' => '1', 'option_label' => 'Có'];
                if (isset($usedSet['0'])) $opts[] = ['option_value' => '0', 'option_label' => 'Không'];
                if (empty($opts)) continue;
                $attr['options'] = $opts;
            } elseif ($attr['data_type'] === 'number' || $attr['data_type'] === 'decimal') {
                $nums = array_map('floatval', array_keys($usedSet));
                $attr['range'] = ['min' => min($nums), 'max' => max($nums)];
                // Cung cấp các lựa chọn số thực tế đang có trong DB
                sort($nums);
                $attr['options'] = array_map(fn($n) => [
                    'option_value' => (string)$n,
                    'option_label' => (string)$n . (!empty($attr['unit']) ? (' ' . $attr['unit']) : '')
                ], array_values(array_unique($nums)));
            }
            $filters[] = $attr;
        }
        $t['filters'] = $filters;
    }
    unset($t);

    json_response(['success' => true, 'data' => $types]);
} catch (Throwable $e) {
    error_log('[Client Product Types Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi tải loại sản phẩm.'], 500);
}
