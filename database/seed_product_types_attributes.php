<?php
declare(strict_types=1);

/**
 * Script khởi tạo dữ liệu mẫu Idempotent cho Loại sản phẩm, Thuộc tính động & Lựa chọn Bloomora.
 * Có thể chạy lại nhiều lần mà không tạo trùng dữ liệu.
 */
require_once __DIR__ . '/../core/bootstrap.php';

$pdo = getDBConnection();

$types = [
    ['bouquet',       'Bó hoa',       'bo-hoa',       'Sản phẩm hoa tươi kết hợp nhiều cành, gói bằng giấy nghệ thuật và ruy băng.', 'ph-flower-tulip', 1],
    ['basket',        'Giỏ hoa',      'gio-hoa',      'Sản phẩm hoa cắm trong giỏ mây, tre, gỗ hoặc khay đan nghệ thuật.',       'ph-basket',       2],
    ['box',           'Hộp hoa',      'hop-hoa',      'Sản phẩm hoa được cắm và trình bày trong hộp giấy cứng, mica hoặc hộp gỗ.',  'ph-gift',         3],
    ['vase',          'Bình hoa',     'binh-hoa',     'Hoa cắm sẵn trong bình gốm, sứ, thủy tinh hoặc cành hoa cắm bình.',          'ph-wine',         4],
    ['stand',         'Kệ hoa',       'ke-hoa',       'Kệ hoa chúc mừng khai trương, sự kiện hoặc kệ chia buồn nhiều tầng.',        'ph-storefront',   5],
    ['wreath',        'Vòng hoa',     'vong-hoa',     'Vòng hoa tang lễ, vòng hoa thánh giá hoặc vòng hoa treo trang trí.',          'ph-circle-dashed',6],
    ['orchid_pot',    'Chậu lan',     'chau-lan',     'Chậu lan hồ điệp phong thủy từ 1–20+ cành kèm tiểu cảnh nghệ thuật.',       'ph-crown',        7],
    ['single_stem',   'Hoa đơn',      'hoa-don',      'Hoa cắt cành bán lẻ hoặc bó đơn 1–3 cành tối giản.',                         'ph-leaf',         8],
    ['combo',         'Combo',        'combo',        'Bộ sản phẩm kết hợp hoa tươi cùng trái cây, socola, gấu bông hoặc nến.',     'ph-sparkle',      9],
    ['teddy',         'Gấu bông',     'gau-bong',     'Thú nhồi bông quà tặng kèm hoa hoặc tặng riêng.',                            'ph-heart',        10],
    ['greeting_card', 'Thiệp',        'thiep',        'Thiệp chúc mừng, thiệp mỹ thuật ép kim hoặc thiệp viết lời chúc.',           'ph-envelope-open',11],
    ['accessory',     'Phụ kiện hoa', 'phu-kien-hoa', 'Bình cắm, giấy gói, ruy băng, giỏ đan và phụ kiện trang trí hoa.',           'ph-scissors',     12],
];

$attrDefs = [
    // Các thuộc tính cốt lõi về hoa và cấu trúc dùng chung
    ['primary_flower',       'Loại hoa chính',         'multi_select', null,   1, 'Các loại hoa chủ đạo của sản phẩm', [
        ['hoa-hong', 'Hoa hồng'], ['huong-duong', 'Hướng dương'], ['tulip', 'Tulip'], ['baby', 'Hoa baby'],
        ['cuc-hoa-mi', 'Cúc họa mi'], ['cuc-mau-don', 'Cúc mẫu đơn'], ['cam-tu-cau', 'Cẩm tú cầu'],
        ['lan-ho-diep', 'Lan hồ điệp'], ['lan-vu-nu', 'Lan vũ nữ'], ['lan-thai', 'Lan Thái / Mokara'],
        ['cat-tuong', 'Cát tường'], ['cam-chuong', 'Cẩm chướng'], ['dong-tien', 'Đồng tiền'],
        ['dao-dong', 'Đào đông'], ['tuyet-mai', 'Tuyết mai'], ['mau-don', 'Mẫu đơn'],
        ['hoa-ly', 'Hoa ly'], ['phi-yen', 'Phi yến'], ['hong-mon', 'Hồng môn'], ['cay-canh', 'Cây & lá trang trí']
    ]],
    ['secondary_flower',     'Loại hoa phụ',           'text',         null,   0, 'Hoa phụ và lá điểm xuyết', []],
    ['flower_type',          'Loại hoa',               'select',       null,   1, 'Loài hoa chính của bình hoa hoặc hoa đơn', [
        ['hoa-hong', 'Hoa hồng'], ['huong-duong', 'Hướng dương'], ['tulip', 'Tulip'], ['baby', 'Hoa baby'],
        ['cuc-hoa-mi', 'Cúc họa mi'], ['dao-dong', 'Đào đông'], ['tuyet-mai', 'Tuyết mai'],
        ['hoa-ly', 'Hoa ly'], ['dong-tien', 'Đồng tiền'], ['lan-vu-nu', 'Lan vũ nữ']
    ]],
    ['flower_cultivar',      'Giống hoa',              'text',         null,   0, 'Giống hoa cụ thể (VD: Explorer Ecuador, Juliet, Ohara)', []],
    ['orchid_variety',       'Giống lan',              'select',       null,   1, 'Giống lan hồ điệp', [
        ['dai-ho-diep-trang', 'Đại hồ điệp trắng nhụy tím'],
        ['ho-diep-vang-hoang-kim', 'Hồ điệp vàng hoàng kim'],
        ['dai-ho-diep-tim', 'Đại hồ điệp tím Huế'],
        ['ho-diep-dot-bien', 'Hồ điệp mini / Đột biến'],
        ['ho-diep-mix', 'Hồ điệp phối nhiều màu']
    ]],
    ['stem_count',           'Số lượng cành',          'number',       'cành', 1, 'Số lượng cành/bông tiêu chuẩn', []],
    ['branch_count',         'Số nhánh hoa',           'number',       'nhánh',0, 'Số nhánh phân chia trên cành lan', []],
    ['pot_count',            'Số chậu',                'number',       'chậu', 0, 'Số chậu ghép thành bộ', []],
    ['dominant_color',       'Màu sắc chủ đạo',        'select',       null,   1, 'Tông màu chủ đạo giúp khách lọc nhanh', [
        ['do', 'Đỏ'], ['hong', 'Hồng'], ['vang', 'Vàng'], ['cam', 'Cam'],
        ['trang', 'Trắng'], ['tim', 'Tím'], ['xanh', 'Xanh'], ['pastel', 'Pastel / Đa sắc']
    ]],
    ['design_style',         'Phong cách',             'select',       null,   1, 'Phong cách thẩm mỹ tổng thể', [
        ['hien-dai', 'Hiện đại'], ['han-quoc', 'Hàn Quốc'], ['toi-gian', 'Tối giản (Minimalist)'],
        ['sang-trong', 'Sang trọng (Luxury)'], ['lang-man', 'Lãng mạn (Romantic)'],
        ['vintage', 'Vintage / Mộc mạc'], ['trang-nghiem', 'Trang nghiêm']
    ]],
    ['dimensions',           'Kích thước',             'dimension',    'cm',   0, 'Chiều cao, chiều rộng, chiều dài ước tính', []],
    ['overall_height_cm',    'Chiều cao tổng thể',     'number',       'cm',   1, 'Chiều cao tổng thể tính bằng cm', []],
    ['overall_width_cm',     'Chiều rộng',             'number',       'cm',   0, 'Chiều rộng hoặc tán ngang tính bằng cm', []],

    // Thuộc tính riêng cho Bó hoa
    ['bouquet_style',        'Kiểu bó',                'select',       null,   1, 'Dáng bó hoa', [
        ['tron', 'Bó tròn cổ điển'], ['dai', 'Bó dài thanh lịch'],
        ['tu-nhien', 'Bó tự nhiên (Free-style)'], ['han-quoc', 'Bó xòe Hàn Quốc'], ['mini', 'Bó mini gọn nhẹ']
    ]],
    ['wrapping_material',    'Giấy gói',               'select',       null,   1, 'Chất liệu giấy gói bên ngoài', [
        ['giay-kraft', 'Giấy kraft / xi măng'], ['giay-lua-han', 'Giấy lụa Hàn Quốc'],
        ['giay-bao-vintage', 'Giấy báo nghệ thuật'], ['giay-my-thuat', 'Giấy mỹ thuật cao cấp'],
        ['giay-nen', 'Giấy nến / Mờ chống nước'], ['giay-da-kim-tuyen', 'Giấy dạ / Voan mây']
    ]],
    ['wrapping_color',       'Màu giấy gói',           'select',       null,   0, 'Màu chủ đạo của lớp giấy gói', [
        ['nau-kraft', 'Nâu kraft'], ['den', 'Đen nhung / Đen mờ'], ['trang-kem', 'Trắng / Kem beige'],
        ['hong-nude', 'Hồng pastel / Nude'], ['xam-khoi', 'Xám khói'], ['xanh-reu', 'Xanh rêu / Navy'], ['da-sac', 'Họa tiết / Trong suốt']
    ]],
    ['ribbon_type',          'Loại ruy băng',          'select',       null,   0, 'Chất liệu nơ / ruy băng', [
        ['lua-satin', 'Ruy băng lụa satin'], ['voan-ren', 'Voan / Ren tinh xảo'],
        ['nhung', 'Ruy băng nhung'], ['day-thung-moc', 'Dây thừng mộc / Dây cói']
    ]],

    // Thuộc tính riêng cho Giỏ hoa
    ['basket_material',      'Chất liệu giỏ',          'select',       null,   1, 'Chất liệu làm giỏ hoa', [
        ['may-tre', 'Mây / Tre đan'], ['go-thong', 'Gỗ thông / Lẵng gỗ'], ['khay-coi', 'Khay cói / Vải bố']
    ]],
    ['basket_style',         'Kiểu giỏ',               'select',       null,   0, 'Kiểu dáng giỏ', [
        ['gio-tron', 'Giỏ tròn'], ['gio-quai-xach', 'Giỏ có quai xách'],
        ['khay-chu-nhat', 'Khay gỗ / Giỏ chữ nhật'], ['gio-cam-tay', 'Giỏ mộc đan mắt cáo']
    ]],
    ['basket_color',         'Màu giỏ',                'text',         null,   0, 'Màu sắc của giỏ', []],
    ['basket_size',          'Kích thước giỏ',         'text',         'cm',   0, 'Kích thước tổng thể giỏ hoa', []],
    ['arrangement_facing',   'Kiểu sắp xếp',           'select',       null,   0, 'Hướng mặt hoa', [
        ['mot-mat', 'Cắm một mặt (trưng bàn/quầy)'], ['nhieu-mat', 'Cắm tròn nhiều mặt (360°)']
    ]],
    ['decor_accessories',    'Phụ kiện',               'text',         null,   0, 'Nơ, bảng khắc tên, thiệp, đèn LED...', []],

    // Thuộc tính riêng cho Hộp hoa
    ['box_style',            'Kiểu hộp',               'select',       null,   1, 'Hình dáng hộp hoa', [
        ['tron', 'Hộp tròn'], ['vuong', 'Hộp vuông'], ['chu-nhat', 'Hộp chữ nhật'],
        ['trai-tim', 'Hộp trái tim'], ['co-quai', 'Hộp có quai xách']
    ]],
    ['box_material',         'Chất liệu hộp',          'select',       null,   1, 'Vật liệu chế tác hộp', [
        ['giay-cung', 'Giấy cứng mỹ thuật cao cấp'], ['mica-acrylic', 'Mica / Acrylic trong suốt'], ['go-nguyen-khoi', 'Gỗ tự nhiên']
    ]],
    ['box_color',            'Màu hộp',                'text',         null,   0, 'Màu sắc vỏ hộp', []],
    ['box_size',             'Kích thước hộp',         'text',         'cm',   0, 'Kích thước hộp hoa', []],
    ['box_arrangement',      'Kiểu sắp xếp',           'select',       null,   0, 'Cách bố trí hoa trong hộp', [
        ['phu-mat', 'Hoa phủ đầy mặt hộp'], ['cam-tang', 'Hoa cắm tầng nổi'], ['hoa-kho-decor', 'Sắp đặt hoa khô & phụ kiện']
    ]],

    // Thuộc tính riêng cho Bình hoa
    ['vase_material',        'Chất liệu bình',         'select',       null,   1, 'Chất liệu bình cắm hoa', [
        ['gom-su', 'Gốm sứ / Sứ Bát Tràng'], ['thuy-tinh', 'Thủy tinh'],
        ['su-men-moc', 'Sứ men mộc / Khay gốm'], ['khong-kem-binh', 'Không kèm bình (cắm bình sẵn tại nhà)']
    ]],
    ['vase_style',           'Kiểu bình',              'select',       null,   0, 'Kiểu dáng bình hoa', [
        ['tru-cao', 'Bình trụ / Cổ cao'], ['bau-tron', 'Bình bầu tròn'], ['khay-thap', 'Khay / Đĩa nghệ thuật'], ['bo-cam-binh', 'Bó cành cắm bình']
    ]],
    ['vase_color',           'Màu bình',               'text',         null,   0, 'Màu sắc bình cắm', []],
    ['vase_height_cm',       'Chiều cao bình',         'number',       'cm',   0, 'Chiều cao riêng của bình', []],
    ['vase_diameter_cm',     'Đường kính bình',        'number',       'cm',   0, 'Đường kính miệng bình', []],
    ['vase_arrangement',     'Kiểu cắm',               'select',       null,   0, 'Phong cách cắm bình', [
        ['nghe-thuat', 'Nghệ thuật / Bonsai'], ['tu-nhien', 'Tự nhiên hiện đại'], ['doi-xung', 'Đối xứng để bàn']
    ]],
    ['includes_vase',        'Bình có đi kèm sản phẩm','boolean',      null,   1, 'Sản phẩm bán kèm sẵn bình hay chỉ hoa cành', []],

    // Stand (Kệ hoa) & Wreath (Vòng hoa)
    ['stand_tiers',          'Số tầng',                'select',       'tầng', 1, 'Số tầng của kệ hoa', [
        ['1', '1 tầng'], ['2', '2 tầng'], ['3', '3 tầng']
    ]],
    ['stand_structure',      'Kết cấu kệ / khung',     'select',       null,   0, 'Kiểu dáng khung đỡ', [
        ['ke-3-chan', 'Kệ 3 chân truyền thống'], ['ke-hien-dai', 'Kệ thanh mảnh hiện đại'],
        ['vong-tron', 'Vòng tròn truyền thống'], ['thanh-gia', 'Hình Thánh Giá']
    ]],
    ['frame_material',       'Chất liệu khung',        'select',       null,   1, 'Vật liệu làm khung/chân kệ', [
        ['sat-son-tinh-dien', 'Sắt sơn tĩnh điện'], ['go-tu-nhien', 'Gỗ tự nhiên'], ['xop-khung-luoi', 'Khung lưới kết xốp']
    ]],
    ['banner_template',      'Nội dung băng rôn mẫu',  'text',         null,   0, 'Gợi ý chữ in trên băng rôn (khách có thể đổi lúc đặt)', []],
    ['wreath_diameter_cm',   'Đường kính vòng',        'number',       'cm',   1, 'Đường kính vòng hoa (cm)', []],

    // Orchid pot (Chậu lan)
    ['pot_material',         'Chất liệu chậu',         'select',       null,   1, 'Chất liệu chậu trồng/ghép lan', [
        ['su-bat-trang', 'Sứ Bát Tràng tráng men'], ['composite', 'Composite cao cấp'], ['kham-hoa-van', 'Chậu khảm hoa văn']
    ]],
    ['pot_style',            'Kiểu chậu',              'text',         null,   0, 'Kiểu dáng chậu (tròn, thố cao, bát tràng...)', []],
    ['pot_size',             'Kích thước chậu',        'text',         'cm',   0, 'Đường kính/chiều cao chậu', []],

    // Single stem (Hoa đơn)
    ['stem_length_cm',       'Chiều dài cành',         'number',       'cm',   0, 'Chiều dài cành hoa (cm)', []],
    ['bloom_stage',          'Độ nở',                  'select',       null,   1, 'Tình trạng độ nở của hoa', [
        ['nu-chum-chim', 'Nụ chúm chím (giữ lâu)'], ['no-50', 'Nở vừa 50%'], ['no-ro', 'Nở rộ rực rỡ']
    ]],
    ['sale_unit',            'Đơn vị bán',             'select',       null,   0, 'Đơn vị tính khi bán hoa đơn', [
        ['canh', 'Cành lẻ'], ['bo-nho', 'Bó nhỏ tối giản']
    ]],
    ['packaging_spec',       'Quy cách đóng gói',      'text',         null,   0, 'Cách bọc giấy hoặc đóng gói bảo vệ sản phẩm', []],

    // Combo
    ['combo_packaging',      'Quy cách đóng gói combo','text',         null,   0, 'Khay mây, hộp quà, giỏ lót lụa...', []],
    ['combo_substitution',   'Chính sách thay thế thành phần', 'textarea', null, 0, 'Quy định đổi hoa/trái cây tương đương khi trái mùa', []],

    // Teddy (Gấu bông)
    ['toy_height_cm',        'Chiều cao',              'number',       'cm',   1, 'Chiều cao gấu bông (cm)', []],
    ['material',             'Chất liệu',              'select',       null,   1, 'Chất liệu chính của sản phẩm', [
        ['nhung-min', 'Vải nhung mịn / Bông PP'], ['long-cuu', 'Vải lông cừu'],
        ['giay-my-thuat', 'Giấy mỹ thuật'], ['thuy-tinh', 'Thủy tinh'], ['gom-su', 'Gốm sứ'], ['lua-satin', 'Lụa satin / Kraft']
    ]],
    ['toy_style',            'Kiểu dáng',              'text',         null,   0, 'VD: Gấu cử nhân, gấu ôm tim, thỏ tai dài', []],

    // Greeting card (Thiệp)
    ['card_size',            'Kích thước thiệp',       'text',         'cm',   0, 'VD: 10x15 cm, 12x18 cm', []],
    ['card_theme',           'Chủ đề',                 'select',       null,   1, 'Chủ đề sử dụng thiệp', [
        ['sinh-nhat', 'Sinh nhật'], ['khai-truong', 'Khai trương'], ['tinh-yeu', 'Tình yêu'],
        ['tri-an', 'Tri ân / Tốt nghiệp'], ['chia-buon', 'Chia buồn']
    ]],
    ['card_design_style',    'Kiểu thiết kế',          'select',       null,   0, 'Quy cách gập & gia công thiệp', [
        ['gap-doi', 'Thiệp gấp đôi'], ['thiep-don', 'Thiệp đơn ép kim'], ['pop-up-3d', 'Thiệp 3D Pop-up']
    ]],
    ['allow_custom_message', 'Hỗ trợ lời chúc cá nhân','boolean',      null,   1, 'Cho phép khách nhập lời chúc cá nhân khi đặt hàng', []],
    ['char_limit',           'Giới hạn ký tự',         'number',       'ký tự',0, 'Số ký tự tối đa in trên thiệp', []],

    // Accessory (Phụ kiện hoa)
    ['accessory_type',       'Loại phụ kiện',          'select',       null,   1, 'Phân nhóm phụ kiện hoa', [
        ['binh-cam', 'Bình cắm hoa'], ['giay-goi', 'Giấy gói hoa'], ['ruy-bang', 'Ruy băng / Nơ'],
        ['gio-dan', 'Giỏ / Hộp đựng'], ['trang-tri', 'Xốp / Đèn / Phụ kiện trang trí']
    ]],
    ['usage_purpose',        'Công dụng',              'text',         null,   0, 'Mục đích sử dụng phụ kiện', []],
    ['acc_unit',             'Đơn vị tính',            'text',         null,   0, 'VD: Cái, Cuộn, Xấp 20 tờ', []],
];

// Ánh xạ Mã loại SP => danh sách [attrCode, isRequired, isFilterable, isVisible, sortOrder]
$typeMappings = [
    'bouquet' => [
        ['primary_flower',    1, 1, 1, 1],
        ['secondary_flower',  0, 0, 1, 2],
        ['stem_count',        0, 1, 1, 3],
        ['dominant_color',    1, 1, 1, 4],
        ['bouquet_style',     1, 1, 1, 5],
        ['wrapping_material', 0, 0, 1, 6],
        ['wrapping_color',    0, 0, 1, 7],
        ['ribbon_type',       0, 0, 1, 8],
        ['dimensions',        0, 0, 1, 9],
        ['design_style',      0, 1, 1, 10],
    ],
    'basket' => [
        ['primary_flower',    1, 1, 1, 1],
        ['secondary_flower',  0, 0, 1, 2],
        ['basket_material',   1, 1, 1, 3],
        ['basket_style',      0, 0, 1, 4],
        ['basket_color',      0, 0, 1, 5],
        ['basket_size',       0, 0, 1, 6],
        ['stem_count',        0, 0, 1, 7],
        ['arrangement_facing',0, 0, 1, 8],
        ['decor_accessories', 0, 0, 1, 9],
        ['dominant_color',    1, 1, 1, 10],
    ],
    'box' => [
        ['primary_flower',    1, 1, 1, 1],
        ['secondary_flower',  0, 0, 1, 2],
        ['box_style',         1, 1, 1, 3],
        ['box_material',      1, 1, 1, 4],
        ['box_color',         0, 0, 1, 5],
        ['box_size',          0, 0, 1, 6],
        ['stem_count',        0, 0, 1, 7],
        ['box_arrangement',   0, 0, 1, 8],
        ['decor_accessories', 0, 0, 1, 9],
        ['dominant_color',    1, 1, 1, 10],
    ],
    'vase' => [
        ['flower_type',       1, 1, 1, 1],
        ['stem_count',        0, 0, 1, 2],
        ['vase_material',     1, 1, 1, 3],
        ['vase_style',        0, 1, 1, 4],
        ['vase_color',        0, 0, 1, 5],
        ['vase_height_cm',    0, 0, 1, 6],
        ['vase_diameter_cm',  0, 0, 1, 7],
        ['vase_arrangement',  0, 0, 1, 8],
        ['includes_vase',     1, 1, 1, 9],
        ['dominant_color',    0, 1, 1, 10],
    ],
    'stand' => [
        ['primary_flower',    1, 1, 1, 1],
        ['secondary_flower',  0, 0, 1, 2],
        ['stand_tiers',       1, 1, 1, 3],
        ['stand_structure',   0, 0, 1, 4],
        ['frame_material',    0, 0, 1, 5],
        ['overall_height_cm', 1, 0, 1, 6],
        ['overall_width_cm',  0, 0, 1, 7],
        ['dominant_color',    1, 1, 1, 8],
        ['banner_template',   0, 0, 1, 9],
        ['design_style',      0, 1, 1, 10],
    ],
    'wreath' => [
        ['primary_flower',    1, 1, 1, 1],
        ['secondary_flower',  0, 0, 1, 2],
        ['wreath_diameter_cm',0, 0, 1, 3],
        ['dimensions',        0, 0, 1, 4],
        ['stand_structure',   1, 1, 1, 5],
        ['frame_material',    0, 0, 1, 6],
        ['dominant_color',    1, 1, 1, 7],
        ['arrangement_facing',0, 0, 1, 8],
        ['banner_template',   0, 0, 1, 9],
    ],
    'orchid_pot' => [
        ['orchid_variety',    1, 1, 1, 1],
        ['stem_count',        1, 1, 1, 2],
        ['branch_count',      0, 0, 1, 3],
        ['pot_count',         0, 0, 1, 4],
        ['dominant_color',    1, 1, 1, 5],
        ['pot_material',      1, 1, 1, 6],
        ['pot_style',         0, 0, 1, 7],
        ['pot_size',          0, 0, 1, 8],
        ['overall_height_cm', 0, 0, 1, 9],
        ['decor_accessories', 0, 0, 1, 10],
    ],
    'single_stem' => [
        ['flower_type',       1, 1, 1, 1],
        ['flower_cultivar',   0, 0, 1, 2],
        ['dominant_color',    1, 1, 1, 3],
        ['stem_length_cm',    0, 0, 1, 4],
        ['bloom_stage',       0, 1, 1, 5],
        ['sale_unit',         0, 0, 1, 6],
        ['packaging_spec',    0, 0, 1, 7],
    ],
    'combo' => [
        ['primary_flower',    1, 1, 1, 1],
        ['combo_packaging',   0, 0, 1, 2],
        ['decor_accessories', 0, 0, 1, 3],
        ['combo_substitution',0, 0, 1, 4],
        ['dominant_color',    0, 1, 1, 5],
        ['dimensions',        0, 0, 1, 6],
    ],
    'teddy' => [
        ['toy_height_cm',     1, 1, 1, 1],
        ['material',          1, 1, 1, 2],
        ['dominant_color',    1, 1, 1, 3],
        ['toy_style',         0, 0, 1, 4],
        ['decor_accessories', 0, 0, 1, 5],
    ],
    'greeting_card' => [
        ['card_size',            1, 0, 1, 1],
        ['material',             1, 1, 1, 2],
        ['card_theme',           1, 1, 1, 3],
        ['card_design_style',    0, 1, 1, 4],
        ['allow_custom_message', 1, 0, 1, 5],
        ['char_limit',           0, 0, 1, 6],
    ],
    'accessory' => [
        ['accessory_type',    1, 1, 1, 1],
        ['material',          1, 1, 1, 2],
        ['dominant_color',    0, 1, 1, 3],
        ['dimensions',        0, 0, 1, 4],
        ['usage_purpose',     0, 0, 1, 5],
        ['acc_unit',          1, 0, 1, 6],
    ],
];

$pdo->beginTransaction();
try {
    // 1. Seed product_types
    $tStmt = $pdo->prepare("
        INSERT INTO product_types (code, name, slug, description, icon, status, sort_order)
        VALUES (:code, :name, :slug, :desc, :icon, 'active', :sort)
        ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            slug = VALUES(slug),
            description = VALUES(description),
            icon = VALUES(icon),
            sort_order = VALUES(sort_order)
    ");
    foreach ($types as [$code, $name, $slug, $desc, $icon, $sort]) {
        $tStmt->execute([':code' => $code, ':name' => $name, ':slug' => $slug, ':desc' => $desc, ':icon' => $icon, ':sort' => $sort]);
    }

    $typeIdMap = [];
    foreach ($pdo->query("SELECT id, code FROM product_types")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $typeIdMap[$r['code']] = (int)$r['id'];
    }

    // 2. Khởi tạo thuộc tính & các lựa chọn
    $aStmt = $pdo->prepare("
        INSERT INTO attributes (code, name, data_type, unit, is_filterable, description, is_active)
        VALUES (:code, :name, :dtype, :unit, :filt, :desc, 1)
        ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            data_type = VALUES(data_type),
            unit = VALUES(unit),
            is_filterable = VALUES(is_filterable),
            description = VALUES(description)
    ");
    $optStmt = $pdo->prepare("
        INSERT INTO attribute_options (attribute_id, option_value, option_label, sort_order, is_active)
        VALUES (:aid, :val, :lbl, :sort, 1)
        ON DUPLICATE KEY UPDATE
            option_label = VALUES(option_label),
            sort_order = VALUES(sort_order)
    ");

    foreach ($attrDefs as [$code, $name, $dtype, $unit, $filt, $desc, $opts]) {
        $aStmt->execute([':code' => $code, ':name' => $name, ':dtype' => $dtype, ':unit' => $unit, ':filt' => $filt, ':desc' => $desc]);
    }

    $attrIdMap = [];
    foreach ($pdo->query("SELECT id, code FROM attributes")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $attrIdMap[$r['code']] = (int)$r['id'];
    }

    foreach ($attrDefs as [$code, $name, $dtype, $unit, $filt, $desc, $opts]) {
        $aid = $attrIdMap[$code];
        $s = 1;
        foreach ($opts as [$val, $lbl]) {
            $optStmt->execute([':aid' => $aid, ':val' => $val, ':lbl' => $lbl, ':sort' => $s++]);
        }
    }

    // 3. Seed product_type_attributes
    $ptaStmt = $pdo->prepare("
        INSERT INTO product_type_attributes (product_type_id, attribute_id, is_required, is_filterable, is_visible, sort_order)
        VALUES (:tid, :aid, :req, :filt, :vis, :sort)
        ON DUPLICATE KEY UPDATE
            is_required = VALUES(is_required),
            is_filterable = VALUES(is_filterable),
            is_visible = VALUES(is_visible),
            sort_order = VALUES(sort_order)
    ");
    foreach ($typeMappings as $tCode => $rows) {
        $tid = $typeIdMap[$tCode] ?? 0;
        if ($tid <= 0) continue;
        foreach ($rows as [$aCode, $req, $filt, $vis, $sort]) {
            $aid = $attrIdMap[$aCode] ?? 0;
            if ($aid <= 0) continue;
            $ptaStmt->execute([
                ':tid'  => $tid,
                ':aid'  => $aid,
                ':req'  => $req,
                ':filt' => $filt,
                ':vis'  => $vis,
                ':sort' => $sort
            ]);
        }
    }

    $pdo->commit();
    echo "Seeded " . count($typeIdMap) . " product types, " . count($attrIdMap) . " attributes cleanly.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Seed failed: " . $e->getMessage() . "\n");
    exit(1);
}
