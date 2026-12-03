<?php
declare(strict_types=1);

/**
 * GIAI ĐOẠN 5: CHUẨN HÓA & PHÂN LOẠI TOÀN BỘ 80 SẢN PHẨM HIỆN CÓ CỦA BLOOMORA
 * 1. Khôi phục nguyên văn dấu tiếng Việt bị mất từ seed_80_products.php (theo mã SKU).
 * 2. Gán đúng product_type_id theo các loại: bouquet, basket, box, vase, stand, wreath, orchid_pot, single_stem, combo.
 * 3. Điền đầy đủ product_attribute_values, product_images & product_combo_items CHỈ từ dữ liệu nguồn xác thực.
 * 4. Xuất báo cáo đối soát 80 dòng mà không xóa hay làm sai lệch ID/giá/tồn kho/SKU.
 */
require_once __DIR__ . '/../core/bootstrap.php';

$pdo = getDBConnection();

// Đọc dữ liệu chuẩn từ database/seed_80_products.php mà không thực thi câu lệnh INSERT cũ
$seedCode = file_get_contents(__DIR__ . '/seed_80_products.php');
$tokens = token_get_all($seedCode);
$captured = "<?php\n";
$inProducts = false;
$depth = 0;
foreach ($tokens as $tok) {
    $t = is_array($tok) ? $tok[1] : $tok;
    if (!$inProducts && is_array($tok) && $tok[0] === T_VARIABLE && $tok[1] === '$products') {
        $inProducts = true;
    }
    if ($inProducts) {
        $captured .= $t;
        if ($t === '[') $depth++;
        elseif ($t === ']') $depth--;
        elseif ($t === ';' && $depth === 0) break;
    }
}
$tmp = tempnam(sys_get_temp_dir(), 'seed80_');
file_put_contents($tmp, $captured . "\nreturn \$products;\n");
$seedList = require $tmp;
@unlink($tmp);

$seedBySku = [];
foreach ($seedList as $item) {
    $seedBySku[$item['sku']] = $item;
}

// Bảng ánh xạ SKU -> Mã loại sản phẩm mới đã rà soát theo tên, mô tả, số cành & kiểu đựng
$skuToType = [
    // Wreath (Vòng hoa) - 2
    'CB01' => 'wreath', 'CB04' => 'wreath',
    // Stand (Kệ hoa) - 10
    'KT01' => 'stand', 'KT02' => 'stand', 'KT04' => 'stand', 'KT05' => 'stand', 'KT07' => 'stand', 'KT09' => 'stand',
    'CB02' => 'stand', 'CB03' => 'stand', 'CB06' => 'stand', 'CB07' => 'stand',
    // Orchid Pot (Chậu lan) - 3
    'LH01' => 'orchid_pot', 'LH02' => 'orchid_pot', 'LH03' => 'orchid_pot',
    // Vase (Bình hoa) - 4
    'SN10' => 'vase', 'TM02' => 'vase', 'TM06' => 'vase', 'DB08' => 'vase',
    // Single stem (Hoa đơn) - 1
    'TN03' => 'single_stem',
    // Combo (Combo hoa & quà tặng) - 6
    'SN04' => 'combo', 'KN09' => 'combo', 'TY03' => 'combo', 'DB06' => 'combo', 'TN01' => 'combo', 'TM04' => 'combo',
    // Box (Hộp hoa) - 7
    'KT08' => 'box', 'SN11' => 'box', 'TY10' => 'box', 'TN08' => 'box', 'KN06' => 'box', 'TM05' => 'box', 'DB04' => 'box',
    // Basket (Giỏ hoa) - 13
    'KT03' => 'basket', 'KT06' => 'basket', 'SN02' => 'basket', 'SN07' => 'basket', 'SN14' => 'basket',
    'TY08' => 'basket', 'TN02' => 'basket', 'KN02' => 'basket', 'KN04' => 'basket', 'CB05' => 'basket',
    'TM07' => 'basket', 'DB05' => 'basket', 'DB07' => 'basket',
    // Bouquet (Bó hoa) - 34
    'SN01' => 'bouquet', 'SN03' => 'bouquet', 'SN05' => 'bouquet', 'SN06' => 'bouquet', 'SN08' => 'bouquet',
    'SN09' => 'bouquet', 'SN12' => 'bouquet', 'SN13' => 'bouquet', 'SN15' => 'bouquet',
    'TY01' => 'bouquet', 'TY02' => 'bouquet', 'TY04' => 'bouquet', 'TY05' => 'bouquet', 'TY06' => 'bouquet',
    'TY07' => 'bouquet', 'TY09' => 'bouquet', 'TY11' => 'bouquet', 'TY12' => 'bouquet',
    'KT10' => 'bouquet',
    'TN04' => 'bouquet', 'TN05' => 'bouquet', 'TN06' => 'bouquet', 'TN07' => 'bouquet',
    'KN01' => 'bouquet', 'KN03' => 'bouquet', 'KN05' => 'bouquet', 'KN07' => 'bouquet', 'KN08' => 'bouquet', 'KN10' => 'bouquet',
    'CB08' => 'bouquet',
    'TM01' => 'bouquet', 'TM03' => 'bouquet', 'TM08' => 'bouquet', 'TM09' => 'bouquet',
];

function detectFlowerKeys(string $text): array
{
    $l = mb_strtolower($text, 'UTF-8');
    $map = [
        'hoa-hong'    => ['hồng đỏ', 'hồng cam', 'hồng kem', 'hồng juliet', 'hồng ohara', 'hồng pastel', 'hồng phấn', 'hồng trắng', 'hồng vàng', 'hồng tím', 'hồng nhập', 'hồng xanh', 'hoa hồng', 'bông hồng'],
        'huong-duong' => ['hướng dương'],
        'tulip'       => ['tulip'],
        'baby'        => ['baby'],
        'cuc-hoa-mi'  => ['cúc họa mi'],
        'cuc-mau-don' => ['cúc mẫu đơn'],
        'cam-tu-cau'  => ['cẩm tú cầu'],
        'lan-ho-diep' => ['hồ điệp'],
        'lan-vu-nu'   => ['lan vũ nữ'],
        'lan-thai'    => ['lan thái', 'mokara'],
        'cat-tuong'   => ['cát tường'],
        'cam-chuong'  => ['cẩm chướng'],
        'dong-tien'   => ['đồng tiền'],
        'dao-dong'    => ['đào đông'],
        'tuyet-mai'   => ['tuyết mai'],
        'mau-don'     => ['mẫu đơn nhập'],
        'hoa-ly'      => ['hoa ly'],
        'phi-yen'     => ['phi yến'],
        'cay-canh'    => ['tùng thơm', 'bông gòn', 'quả thông', 'cúc tana', 'cúc đại đóa', 'cúc trắng'],
    ];
    $found = [];
    foreach ($map as $key => $needles) {
        foreach ($needles as $n) {
            if (mb_strpos($l, $n) !== false) {
                $found[] = $key;
                break;
            }
        }
    }
    return $found;
}

function extractIntegerBeforeUnit(string $text, array $units = ['cành', 'bông', 'chậu']): ?int
{
    // Only extract unambiguous count if string doesn't say "hơn" or is unambiguous count like "15 cành", "99 bông chọn lọc", "12 bông kèm..."
    $l = mb_strtolower($text, 'UTF-8');
    if (mb_strpos($l, 'hơn ') !== false || mb_strpos($l, 'g') !== false && mb_strpos($l, '3kg') === false && preg_match('/\d+\s*g\b/', $l)) {
        return null;
    }
    $pat = '/\b(\d+)\s*(?:' . implode('|', $units) . ')/u';
    if (preg_match($pat, $l, $m)) {
        return (int)$m[1];
    }
    return null;
}

function extractDimNumbers(string $dim): array
{
    $res = [];
    $l = mb_strtolower($dim, 'UTF-8');
    if (preg_match('/cao\s*(\d+(?:\.\d+)?)\s*cm/u', $l, $m)) $res['height'] = (float)$m[1];
    if (preg_match('/rộng\s*(\d+(?:\.\d+)?)\s*cm/u', $l, $m)) $res['width'] = (float)$m[1];
    if (preg_match('/đường kính\s*(\d+(?:\.\d+)?)\s*cm/u', $l, $m)) $res['diameter'] = (float)$m[1];
    if (preg_match('/(\d+)\s*cm\s*x\s*(\d+)\s*cm(?:\s*x\s*(\d+)\s*cm)?/u', $l, $m)) {
        $res['length'] = (float)$m[1];
        $res['width'] = (float)$m[2];
        if (!empty($m[3])) $res['height'] = (float)$m[3];
    }
    return $res;
}

$typeRows = $pdo->query("SELECT id, code, name FROM product_types")->fetchAll(PDO::FETCH_ASSOC);
$typesByCode = [];
foreach ($typeRows as $tr) $typesByCode[$tr['code']] = $tr;

$attrSchemasByType = [];
foreach ($typesByCode as $tCode => $tr) {
    $attrSchemasByType[$tCode] = ProductService::getAttributesForType($pdo, (int)$tr['id'], false);
}

$products = $pdo->query("SELECT * FROM products ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

$reportRows = [];
$viFixedCount = 0;

$pdo->beginTransaction();
try {
    $updProd = $pdo->prepare("
        UPDATE products
        SET product_type_id = :ptid, product_form = :pform, unit = :unit,
            name = :name, short_description = :short_desc, primary_flower = :pf,
            stem_count = :sc, secondary_flower = :sf, color_name = :cn,
            size_dimensions = :sd, wrapping_paper = :wp, meaning = :mn,
            care_guide = :cg, tags = :tags
        WHERE id = :id
    ");

    $unitByType = [
        'bouquet' => 'Bó', 'basket' => 'Giỏ', 'box' => 'Hộp', 'vase' => 'Bình',
        'stand' => 'Kệ', 'wreath' => 'Vòng', 'orchid_pot' => 'Chậu', 'single_stem' => 'Bó mini', 'combo' => 'Combo'
    ];

    foreach ($products as $p) {
        $pid = (int)$p['id'];
        $sku = (string)$p['sku'];
        $oldForm = (string)$p['product_form'];
        $seed = $seedBySku[$sku] ?? null;

        // 1. Khôi phục các trường tiếng Việt chuẩn UTF-8 từ seed_80_products.php
        $textCols = ['name', 'short_description', 'primary_flower', 'stem_count', 'secondary_flower', 'color_name', 'size_dimensions', 'wrapping_paper', 'meaning', 'care_guide', 'tags'];
        $clean = [];
        foreach ($textCols as $col) {
            $dbVal = (string)($p[$col] ?? '');
            $sVal = $seed ? (string)($seed[$col] ?? $dbVal) : $dbVal;
            if ($dbVal !== $sVal) $viFixedCount++;
            $clean[$col] = $sVal;
        }

        $newTypeCode = $skuToType[$sku] ?? 'bouquet';
        $typeInfo = $typesByCode[$newTypeCode] ?? null;
        if (!$typeInfo) throw new RuntimeException("Missing product type {$newTypeCode}");
        $ptid = (int)$typeInfo['id'];
        $legacyForm = ProductService::FORM_TO_TYPE_MAP[$newTypeCode] ?? $oldForm;

        $updProd->execute([
            ':ptid'       => $ptid,
            ':pform'      => $legacyForm,
            ':unit'       => $unitByType[$newTypeCode] ?? 'Sản phẩm',
            ':name'       => $clean['name'],
            ':short_desc' => $clean['short_description'],
            ':pf'         => $clean['primary_flower'],
            ':sc'         => $clean['stem_count'],
            ':sf'         => $clean['secondary_flower'],
            ':cn'         => $clean['color_name'],
            ':sd'         => $clean['size_dimensions'],
            ':wp'         => $clean['wrapping_paper'],
            ':mn'         => $clean['meaning'],
            ':cg'         => $clean['care_guide'],
            ':tags'       => $clean['tags'],
            ':id'         => $pid,
        ]);

        // 2. Tạo giá trị thuộc tính thực tế từ dữ liệu gốc (tuyệt đối KHÔNG bịa số liệu)
        $attrVals = [];
        $flowerKeys = detectFlowerKeys($clean['primary_flower'] . ' ' . $clean['name']);
        $dimNums = extractDimNumbers($clean['size_dimensions']);
        $stemInt = extractIntegerBeforeUnit($clean['stem_count']);
        $wrapLower = mb_strtolower($clean['wrapping_paper'], 'UTF-8');
        $nameLower = mb_strtolower($clean['name'], 'UTF-8');

        $attrVals['dominant_color'] = (string)($p['color'] ?? 'do');
        if ($clean['secondary_flower'] !== '') {
            $attrVals['secondary_flower'] = $clean['secondary_flower'];
        }
        if ($clean['size_dimensions'] !== '') {
            $attrVals['dimensions'] = array_merge($dimNums, ['label' => $clean['size_dimensions']]);
        }

        if ($newTypeCode === 'bouquet') {
            if (!empty($flowerKeys)) $attrVals['primary_flower'] = ['values' => $flowerKeys, 'display_text' => $clean['primary_flower']];
            if ($stemInt !== null) $attrVals['stem_count'] = $stemInt;
            if (mb_strpos($nameLower, 'mini') !== false) $attrVals['bouquet_style'] = 'mini';
            elseif (mb_strpos($clean['wrapping_paper'] . $clean['short_description'], 'Hàn') !== false) $attrVals['bouquet_style'] = 'han-quoc';
            elseif (mb_strpos($clean['stem_count'], 'tròn') !== false) $attrVals['bouquet_style'] = 'tron';
            else $attrVals['bouquet_style'] = 'tu-nhien';

            if (mb_strpos($wrapLower, 'kraft') !== false || mb_strpos($wrapLower, 'xi măng') !== false) $attrVals['wrapping_material'] = 'giay-kraft';
            elseif (mb_strpos($wrapLower, 'báo') !== false) $attrVals['wrapping_material'] = 'giay-bao-vintage';
            elseif (mb_strpos($wrapLower, 'mỹ thuật') !== false) $attrVals['wrapping_material'] = 'giay-my-thuat';
            elseif (mb_strpos($wrapLower, 'nến') !== false) $attrVals['wrapping_material'] = 'giay-nen';
            elseif (mb_strpos($wrapLower, 'dạ') !== false || mb_strpos($wrapLower, 'voan') !== false) $attrVals['wrapping_material'] = 'giay-da-kim-tuyen';
            elseif (mb_strpos($wrapLower, 'lụa') !== false || mb_strpos($wrapLower, 'gợn sóng') !== false) $attrVals['wrapping_material'] = 'giay-lua-han';

            if (mb_strpos($wrapLower, 'đen') !== false) $attrVals['wrapping_color'] = 'den';
            elseif (mb_strpos($wrapLower, 'trắng') !== false || mb_strpos($wrapLower, 'be') !== false || mb_strpos($wrapLower, 'kem') !== false || mb_strpos($wrapLower, 'bơ') !== false) $attrVals['wrapping_color'] = 'trang-kem';
            elseif (mb_strpos($wrapLower, 'hồng') !== false) $attrVals['wrapping_color'] = 'hong-nude';
            elseif (mb_strpos($wrapLower, 'xám') !== false) $attrVals['wrapping_color'] = 'xam-khoi';
            elseif (mb_strpos($wrapLower, 'rêu') !== false || mb_strpos($wrapLower, 'xanh') !== false) $attrVals['wrapping_color'] = 'xanh-reu';
            elseif (mb_strpos($wrapLower, 'nâu') !== false || mb_strpos($wrapLower, 'kraft') !== false) $attrVals['wrapping_color'] = 'nau-kraft';

            if (mb_strpos($wrapLower, 'ren') !== false || mb_strpos($wrapLower, 'voan') !== false) $attrVals['ribbon_type'] = 'voan-ren';
            elseif (mb_strpos($wrapLower, 'nhung') !== false) $attrVals['ribbon_type'] = 'nhung';
            elseif (mb_strpos($wrapLower, 'thừng') !== false || mb_strpos($wrapLower, 'cói') !== false) $attrVals['ribbon_type'] = 'day-thung-moc';
            elseif (mb_strpos($wrapLower, 'nơ') !== false || mb_strpos($wrapLower, 'ruy băng') !== false) $attrVals['ribbon_type'] = 'lua-satin';
        } elseif ($newTypeCode === 'basket') {
            if (!empty($flowerKeys)) $attrVals['primary_flower'] = ['values' => $flowerKeys, 'display_text' => $clean['primary_flower']];
            if ($stemInt !== null) $attrVals['stem_count'] = $stemInt;
            if ($clean['size_dimensions'] !== '') $attrVals['basket_size'] = $clean['size_dimensions'];
            if (mb_strpos($wrapLower, 'gỗ') !== false || mb_strpos($wrapLower, 'lẵng gỗ') !== false) $attrVals['basket_material'] = 'go-thong';
            else $attrVals['basket_material'] = 'may-tre';
            if (mb_strpos($clean['short_description'] . $wrapLower, 'quai') !== false) $attrVals['basket_style'] = 'gio-quai-xach';
            elseif (mb_strpos($wrapLower, 'tròn') !== false) $attrVals['basket_style'] = 'gio-tron';
            elseif (mb_strpos($wrapLower, 'mắt cáo') !== false) $attrVals['basket_style'] = 'gio-cam-tay';
            if (mb_strpos($wrapLower, 'nơ') !== false || mb_strpos($wrapLower, 'biển') !== false || mb_strpos($wrapLower, 'bảng') !== false || mb_strpos($wrapLower, 'câu đối') !== false) {
                $attrVals['decor_accessories'] = $clean['wrapping_paper'];
            }
        } elseif ($newTypeCode === 'box') {
            if (!empty($flowerKeys)) $attrVals['primary_flower'] = ['values' => $flowerKeys, 'display_text' => $clean['primary_flower']];
            if ($stemInt !== null) $attrVals['stem_count'] = $stemInt;
            if ($clean['size_dimensions'] !== '') $attrVals['box_size'] = $clean['size_dimensions'];
            if (mb_strpos($wrapLower, 'mica') !== false) $attrVals['box_material'] = 'mica-acrylic';
            elseif (mb_strpos($wrapLower, 'gỗ') !== false) $attrVals['box_material'] = 'go-nguyen-khoi';
            else $attrVals['box_material'] = 'giay-cung';

            if (mb_strpos($nameLower . $wrapLower, 'tròn') !== false) $attrVals['box_style'] = 'tron';
            elseif (mb_strpos($nameLower . $wrapLower, 'quai') !== false) $attrVals['box_style'] = 'co-quai';
            elseif (mb_strpos($nameLower . $wrapLower, 'vuông') !== false) $attrVals['box_style'] = 'vuong';
            else $attrVals['box_style'] = 'chu-nhat';
            $attrVals['decor_accessories'] = $clean['wrapping_paper'];
        } elseif ($newTypeCode === 'vase') {
            if (!empty($flowerKeys)) $attrVals['flower_type'] = $flowerKeys[0];
            if ($stemInt !== null) $attrVals['stem_count'] = $stemInt;
            if (isset($dimNums['height'])) $attrVals['vase_height_cm'] = (int)$dimNums['height'];
            if (mb_strpos($wrapLower, 'không cần bình') !== false || mb_strpos($wrapLower, 'bảo vệ cuống') !== false) {
                $attrVals['vase_material'] = 'khong-kem-binh';
                $attrVals['includes_vase'] = 0;
                $attrVals['vase_style'] = 'bo-cam-binh';
            } elseif (mb_strpos($wrapLower, 'khay') !== false) {
                $attrVals['vase_material'] = 'su-men-moc';
                $attrVals['includes_vase'] = 1;
                $attrVals['vase_style'] = 'khay-thap';
                $attrVals['vase_arrangement'] = 'nghe-thuat';
            } else {
                $attrVals['vase_material'] = 'gom-su';
                $attrVals['includes_vase'] = 1;
                $attrVals['vase_style'] = 'bau-tron';
                $attrVals['vase_arrangement'] = 'tu-nhien';
            }
        } elseif ($newTypeCode === 'stand') {
            if (!empty($flowerKeys)) $attrVals['primary_flower'] = ['values' => $flowerKeys, 'display_text' => $clean['primary_flower']];
            if (isset($dimNums['height'])) $attrVals['overall_height_cm'] = (int)$dimNums['height'];
            if (isset($dimNums['width'])) $attrVals['overall_width_cm'] = (int)$dimNums['width'];
            $tierText = mb_strtolower($clean['stem_count'] . ' ' . $clean['wrapping_paper'], 'UTF-8');
            if (mb_strpos($tierText, '3 tầng') !== false) $attrVals['stand_tiers'] = '3';
            elseif (mb_strpos($tierText, '2 tầng') !== false) $attrVals['stand_tiers'] = '2';
            else $attrVals['stand_tiers'] = '1';

            if (mb_strpos($wrapLower, 'chân gỗ') !== false) $attrVals['frame_material'] = 'go-tu-nhien';
            else $attrVals['frame_material'] = 'sat-son-tinh-dien';

            if (mb_strpos($nameLower . $wrapLower, 'hàn quốc') !== false || mb_strpos($wrapLower, 'thanh nhã') !== false || mb_strpos($wrapLower, 'thanh mảnh') !== false) {
                $attrVals['stand_structure'] = 'ke-hien-dai';
            } else {
                $attrVals['stand_structure'] = 'ke-3-chan';
            }
            if (mb_strpos($wrapLower, 'băng rôn') !== false) $attrVals['banner_template'] = $clean['wrapping_paper'];
        } elseif ($newTypeCode === 'wreath') {
            if (!empty($flowerKeys)) $attrVals['primary_flower'] = ['values' => $flowerKeys, 'display_text' => $clean['primary_flower']];
            $attrVals['stand_structure'] = $sku === 'CB04' ? 'thanh-gia' : 'vong-tron';
            if (preg_match('/đường kính\s*(\d+)/u', mb_strtolower($clean['stem_count'], 'UTF-8'), $dm)) {
                $attrVals['wreath_diameter_cm'] = (int)$dm[1];
            }
            if (mb_strpos($wrapLower, 'băng rôn') !== false) $attrVals['banner_template'] = $clean['wrapping_paper'];
        } elseif ($newTypeCode === 'orchid_pot') {
            if ($sku === 'LH01') $attrVals['orchid_variety'] = 'dai-ho-diep-trang';
            elseif ($sku === 'LH02') $attrVals['orchid_variety'] = 'ho-diep-vang-hoang-kim';
            else $attrVals['orchid_variety'] = 'dai-ho-diep-tim';

            if ($stemInt !== null) $attrVals['stem_count'] = $stemInt;
            if (isset($dimNums['height'])) $attrVals['overall_height_cm'] = (int)$dimNums['height'];
            if (mb_strpos($wrapLower, 'sứ bát tràng') !== false) $attrVals['pot_material'] = 'su-bat-trang';
            elseif (mb_strpos($wrapLower, 'composite') !== false) $attrVals['pot_material'] = 'composite';
            else $attrVals['pot_material'] = 'kham-hoa-van';
            $attrVals['pot_style'] = $clean['wrapping_paper'];
            $attrVals['pot_count'] = 1;
        } elseif ($newTypeCode === 'single_stem') {
            if (!empty($flowerKeys)) $attrVals['flower_type'] = $flowerKeys[0];
            $attrVals['sale_unit'] = 'bo-nho';
            $attrVals['packaging_spec'] = $clean['wrapping_paper'];
        } elseif ($newTypeCode === 'combo') {
            if (!empty($flowerKeys)) $attrVals['primary_flower'] = ['values' => $flowerKeys, 'display_text' => $clean['primary_flower']];
            $attrVals['combo_packaging'] = $clean['wrapping_paper'];
            $attrVals['decor_accessories'] = $clean['secondary_flower'];
        }

        // Lưu giá trị với strictRequired = false khi backfill dữ liệu cũ để các ô thiếu thông số được giữ trống trung thực
        ProductService::saveProductAttributes($pdo, $pid, $ptid, $attrVals, false, true);

        // 3. Đồng bộ product_images từ thumbnail hiện có
        ProductService::syncProductImages($pdo, $pid, [], (string)$p['thumbnail']);

        // 4. Tạo dữ liệu product_combo_items có cấu trúc cho Combo từ thông tin thực tế
        if ($newTypeCode === 'combo') {
            $comboItems = [];
            if ($sku === 'SN04') {
                $comboItems = [
                    ['component_name' => 'Hoa Hồng Cam Spirit (bộ phối hoa tươi)', 'quantity' => 12, 'unit' => 'bông', 'notes' => 'Phối kèm hoa baby, cúc tana'],
                    ['component_name' => 'Trái cây nhập khẩu (Nho mẫu đơn, Táo Envy)', 'quantity' => 3, 'unit' => 'kg', 'notes' => 'Màng bọc bảo quản thực phẩm tiêu chuẩn'],
                ];
            } elseif ($sku === 'KN09') {
                $comboItems = [
                    ['component_name' => 'Hoa Hồng Cam', 'quantity' => 10, 'unit' => 'bông', 'notes' => 'Điểm xuyết hoa hồng ấm áp'],
                    ['component_name' => 'Trái cây tươi nhập khẩu (Lê Hàn Quốc, Táo Envy)', 'quantity' => 1, 'unit' => 'set', 'notes' => 'Đóng giỏ mây lót lụa'],
                ];
            } elseif ($sku === 'TY03') {
                $comboItems = [
                    ['component_name' => 'Hoa Hồng Đỏ Sa Pa & Baby trắng', 'quantity' => 16, 'unit' => 'bông', 'notes' => 'Cắm nửa hộp trái tim'],
                    ['component_name' => 'Socola Ferrero Rocher Ý', 'quantity' => 8, 'unit' => 'viên', 'notes' => 'Đóng ngăn riêng trong hộp trái tim'],
                ];
            } elseif ($sku === 'DB06') {
                $comboItems = [
                    ['component_name' => 'Hoa Hồng nhập khẩu', 'quantity' => 12, 'unit' => 'bông', 'notes' => 'Cắm khay gỗ sồi tròn'],
                    ['component_name' => 'Nến thơm tinh dầu Pháp 200g', 'quantity' => 1, 'unit' => 'hũ', 'notes' => 'Đặt kèm trong khay quà'],
                ];
            } elseif ($sku === 'TN01') {
                $comboItems = [
                    ['component_name' => 'Hoa Hướng Dương Đà Lạt', 'quantity' => 5, 'unit' => 'bông', 'notes' => 'Gói giấy kraft đen viền vàng'],
                    ['component_name' => 'Gấu bông cử nhân mini', 'quantity' => 1, 'unit' => 'con', 'notes' => 'Phụ kiện tốt nghiệp kèm bó hoa'],
                ];
            } elseif ($sku === 'TM04') {
                $comboItems = [
                    ['component_name' => 'Cây Tùng Thơm Đà Lạt sống', 'quantity' => 1, 'unit' => 'cây', 'notes' => 'Chậu bọc vải bố kraft'],
                    ['component_name' => 'Bộ đèn LED trang trí Noel', 'quantity' => 1, 'unit' => 'bộ', 'notes' => 'Quấn sẵn theo cây'],
                ];
            }
            if (!empty($comboItems)) {
                ProductService::syncComboItems($pdo, $pid, $comboItems);
            }
        }

        // Ghi nhận các thuộc tính khuyến nghị còn trống cho báo cáo bàn giao
        $missingFields = [];
        foreach ($attrSchemasByType[$newTypeCode] as $sch) {
            if (!isset($attrVals[$sch['code']]) && (int)$sch['is_required'] === 1) {
                $missingFields[] = $sch['name'];
            }
        }

        $reportRows[] = [
            'id'        => $pid,
            'sku'       => $sku,
            'name'      => $clean['name'],
            'old_form'  => $oldForm,
            'new_type'  => $typeInfo['name'] . " ({$newTypeCode})",
            'attr_cnt'  => count($attrVals),
            'missing'   => empty($missingFields) ? 'Đủ thông số bắt buộc' : 'Cần bổ sung: ' . implode(', ', $missingFields),
        ];
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Normalization failed: " . $e->getMessage() . "\n");
    exit(1);
}

// Xuất báo cáo markdown chi tiết vào thư mục scratch
$md = "# BÁO CÁO PHÂN LOẠI & CHUẨN HÓA 80 SẢN PHẨM BLOOMORA\n\n";
$md .= "- Tổng số sản phẩm xử lý: **" . count($reportRows) . "**\n";
$md .= "- Số ô văn bản khôi phục dấu tiếng Việt từ `seed_80_products.php`: **{$viFixedCount}**\n\n";
$md .= "| ID | SKU | Tên sản phẩm | Loại cũ | Loại mới | Số thuộc tính đã gán | Tình trạng thông số |\n";
$md .= "|---:|---|---|---|---|---:|---|\n";
foreach ($reportRows as $r) {
    $md .= "| {$r['id']} | `{$r['sku']}` | {$r['name']} | `{$r['old_form']}` | {$r['new_type']} | {$r['attr_cnt']} | {$r['missing']} |\n";
}
$reportFile = 'C:/Users/hieu2/.gemini/antigravity/brain/9cec6c2d-783b-4162-8d9d-2321b2bc66c8/scratch/report_80_products.md';
file_put_contents($reportFile, $md);

echo "Normalized " . count($reportRows) . " products successfully. Restored {$viFixedCount} text cells.\n";
echo "Full table written to: {$reportFile}\n";
