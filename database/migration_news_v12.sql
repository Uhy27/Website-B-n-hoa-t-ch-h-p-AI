-- Migration v12: Hệ thống Tin tức hoa Bloomora (news_categories & news_posts)
-- An toàn, idempotent, không trùng lặp và giữ nguyên dữ liệu hiện có.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS news_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(180) NOT NULL UNIQUE,
    description VARCHAR(500) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS news_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(260) NOT NULL UNIQUE,
    thumbnail VARCHAR(500) NULL,
    excerpt TEXT NULL,
    content LONGTEXT NOT NULL,
    author_id INT NULL,
    status ENUM('draft', 'published', 'hidden', 'deleted') NOT NULL DEFAULT 'published',
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    published_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_news_posts_category FOREIGN KEY (category_id) REFERENCES news_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_news_posts_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL,
    KEY idx_news_status_pub (status, published_at),
    KEY idx_news_cat_status (category_id, status),
    KEY idx_news_featured (is_featured, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO news_categories (id, name, slug, description, status) VALUES
(1, 'Ý nghĩa các loài hoa', 'y-nghia-cac-loai-hoa', 'Khám phá thông điệp cảm xúc đằng sau từng sắc hoa và cách chọn loài hoa thay lời muốn nói.', 'active'),
(2, 'Bí quyết chọn hoa', 'bi-quyet-chon-hoa', 'Hướng dẫn chọn bó hoa, giỏ hoa và kệ hoa chuẩn gu cho sinh nhật, khai trương và dịp lễ.', 'active'),
(3, 'Hướng dẫn chăm sóc hoa', 'huong-dan-cham-soc-hoa', 'Mẹo dưỡng nước, cắt gốc và bảo quản để hoa tươi rạng rỡ lâu ngày tại nhà hoặc văn phòng.', 'active'),
(4, 'Kinh nghiệm mua hoa', 'kinh-nghiem-mua-hoa', 'Lưu ý đặt hoa online đúng hẹn, kiểm tra độ tươi và cách phối màu tinh tế theo ngân sách.', 'active'),
(5, 'Hoa theo mùa', 'hoa-theo-mua', 'Cập nhật những loài hoa đẹp nhất theo từng mùa trong năm tại Đà Lạt và hoa nhập khẩu.', 'active'),
(6, 'Xu hướng quà tặng và trang trí hoa', 'xu-huong-qua-tang-va-trang-tri-hoa', 'Phong cách bó hoa tối giản Hàn Quốc, hộp mica cao cấp và xu hướng trang trí không gian sang trọng.', 'active');

INSERT IGNORE INTO news_posts (id, category_id, title, slug, thumbnail, excerpt, content, author_id, status, is_featured, published_at) VALUES
(1, 1, 'Ý Nghĩa Hoa Hồng Đỏ, Hồng Pastel Và Lan Hồ Điệp Trong Quà Tặng', 'y-nghia-hoa-hong-va-lan-ho-diep', 'uploads/products/bouquets/PRD005/main.webp',
 'Mỗi sắc hoa mang một ngôn ngữ riêng: hồng đỏ thay lời yêu mãnh liệt, hồng pastel dịu dàng tinh tế, còn lan hồ điệp tượng trưng cho thịnh vượng và tri ân.',
 '<p>Khi trao tặng một bó hoa tươi, điều khiến người nhận rung động không chỉ nằm ở vẻ đẹp bên ngoài mà còn ở <strong>thông điệp cảm xúc</strong> mà người tặng gửi gắm.</p><h3>1. Hoa hồng đỏ – Tình yêu sâu sắc và trân trọng</h3><p>Từ lâu hoa hồng đỏ Ecuador hay hồng Đà Lạt cánh dày là biểu tượng của tình yêu nồng nàn và lời cam kết chân thành. Bó hồng đỏ phối lá bạc rất phù hợp cho kỷ niệm ngày cưới, lễ tình nhân hoặc tỏ tình.</p><figure><img src=\"uploads/products/bouquets/PRD005/main.webp\" alt=\"Bó hoa hồng tươi Bloomora\"></figure><h3>2. Hồng pastel &amp; mẫu đơn – Sự dịu dàng thanh lịch</h3><p>Gam hồng kem, hồng phấn mang lại cảm giác nhẹ nhàng, hiện đại và tinh tế, thường được chọn tặng mẹ, chị gái, đồng nghiệp nữ hoặc đối tác yêu thích phong cách tối giản.</p><h3>3. Lan hồ điệp – Đẳng cấp và trường tồn</h3><p>Chậu lan hồ điệp trắng hoặc vàng tượng trưng cho phú quý, cát tường và lời chúc bền vững, là lựa chọn hàng đầu trong dịp khai trương, tân gia và chúc thọ.</p>',
 NULL, 'published', 1, '2026-11-28 09:00:00'),

(2, 2, 'Bí Quyết Chọn Kệ Hoa Khai Trương Hợp Tuổi, Hợp Ngành Nghề Kinh Doanh', 'bi-quyet-chon-ke-hoa-khai-truong', 'uploads/products/flower-stands/PRD001/main.webp',
 'Chọn đúng tông màu đỏ rực rỡ, vàng tài lộc hay xanh dương hiện đại giúp kệ hoa khai trương vừa nổi bật tại sự kiện vừa gửi gắm lời chúc hồng phát trọn vẹn.',
 '<p>Một kệ hoa chúc mừng khai trương chuẩn mực cần hài hòa giữa <strong>tông màu thương hiệu của gia chủ</strong>, không gian đặt kệ và ý nghĩa phong thủy may mắn.</p><h3>1. Tông vàng cam &amp; hướng dương – Năng lượng tài lộc</h3><p>Hoa hướng dương kết hợp lan vàng và hồng cam tượng trưng cho mặt trời rạng rỡ, khởi đầu hanh thông, đặc biệt hợp với cửa hàng mới mở, showroom và doanh nghiệp bán lẻ.</p><figure><img src=\"uploads/products/flower-stands/PRD002/main.webp\" alt=\"Kệ hoa khai trương tông vàng rực rỡ\"></figure><h3>2. Tông đỏ đô &amp; đồng tiền – Hồng phát may mắn</h3><p>Nếu gia chủ ưa chuộng sự trang trọng truyền thống, sắc đỏ kết hợp đồng tiền, môn đỏ và hoa ly tạo ấn tượng mạnh mẽ ngay từ lối vào sảnh.</p><h3>3. Mẹo ghi băng rôn chúc mừng tinh tế</h3><p>Nên viết ngắn gọn 1–2 vế rõ ràng tên người/công ty gửi tặng kèm lời chúc như <em>\"Khai Trương Hồng Phát – Mã Đáo Thành Công\"</em> để dễ đọc từ xa.</p>',
 NULL, 'published', 1, '2026-11-26 10:30:00'),

(3, 3, '5 Bước Chăm Sóc Để Hoa Cắm Bình Tươi Lâu Gấp Đôi Tại Nhà', '5-buoc-cham-soc-hoa-cam-binh-tuoi-lau', 'uploads/products/baskets/PRD003/main.webp',
 'Chỉ với vài thao tác đơn giản như cắt vát gốc 45 độ dưới vòi nước, tỉa sạch lá ngập nước và thay nước mỗi sáng, bình hoa tươi có thể rạng rỡ từ 5–7 ngày.',
 '<p>Hoa tươi sau khi nhận thường nhanh héo nếu vi khuẩn phát triển trong nước hoặc mạch dẫn nước ở cuống hoa bị tắc bọt khí.</p><h3>1. Rửa sạch bình và dùng nước mát sạch</h3><p>Bình cắm cần được rửa bằng nước ấm pha chút nước rửa chén để loại bỏ hoàn toàn vi khuẩn cũ trước khi đổ nước mới.</p><h3>2. Cắt vát gốc 45 độ</h3><p>Dùng kéo sắc cắt xéo cuống hoa khoảng 2–3cm dưới nước chảy giúp tăng diện tích hút nước và tránh bọt khí lọt vào thân.</p><figure><img src=\"uploads/products/baskets/PRD003/main.webp\" alt=\"Giỏ hoa tươi trang trí\"></figure><h3>3. Loại bỏ lá nằm dưới mực nước</h3><p>Lá ngâm nước sẽ nhanh úa và gây mùi hôi, làm hoa tàn sớm. Luôn tuốt sạch phần lá thấp hơn miệng bình.</p><h3>4. Đặt nơi thoáng mát</h3><p>Tránh ánh nắng gắt trực tiếp, luồng gió máy lạnh thổi thẳng và trái cây chín (do khí ethylene làm hoa nở bung nhanh).</p>',
 NULL, 'published', 0, '2026-11-24 14:15:00'),

(4, 4, 'Kinh Nghiệm Đặt Hoa Online Đúng Hẹn Mà Vẫn Đảm Bảo Chuẩn Mẫu', 'kinh-nghiem-dat-hoa-online-dung-hen', 'uploads/products/baskets/PRD006/main.webp',
 'Đặt trước ít nhất 2–4 giờ, chọn khung giờ giao cụ thể và yêu cầu ảnh chụp thành phẩm trước khi ship là 3 bí quyết vàng khi đặt hoa tặng từ xa.',
 '<p>Đặt hoa tươi online giúp bạn gửi trọn tình cảm dù ở xa, nhưng để món quà thật hoàn hảo khi đến tay người nhận, hãy lưu ý 4 kinh nghiệm thực tế sau:</p><ul><li><strong>Đặt sớm trước dịp cao điểm:</strong> Vào ngày 8/3, 20/10, 14/2 hoặc cuối tuần, đặt trước giúp nghệ nhân có đủ thời gian chọn từng cành hoa đẹp nhất.</li><li><strong>Kiểm tra ảnh thành phẩm (QC):</strong> Bloomora luôn chụp ảnh hoa thực tế gửi kiểm tra trước khi bàn giao cho shipper.</li><li><strong>Cung cấp SĐT người nhận chính xác:</strong> Ghi rõ khung giờ nhận lý tưởng (ví dụ 09:00–11:00) để hoa luôn giao đúng lúc tươi nhất.</li></ul><figure><img src=\"uploads/products/baskets/PRD006/main.webp\" alt=\"Giỏ hoa giao nhanh Bloomora\"></figure>',
 NULL, 'published', 0, '2026-11-20 08:45:00'),

(5, 5, 'Mùa Hoa Thu Đông: Sắc Tulip, Cúc Mẫu Đơn Và Hồng Phấn Lên Ngôi', 'mua-hoa-thu-dong-tulip-cuc-mau-don', 'uploads/products/flower-stands/PRD004/main.webp',
 'Tiết trời se lạnh cuối năm là thời điểm lý tưởng để các dòng hoa cánh dày như tulip Hà Lan, cúc mẫu đơn và hồng pastel đạt độ bền màu đẹp nhất.',
 '<p>Mỗi mùa trong năm thiên nhiên lại ưu ái một vài loài hoa nở rộ với sắc hương đặc trưng nhất. Trong tiết trời thu đông dịu nhẹ, các loại hoa ôn đới giữ dáng và bền cánh vượt trội.</p><h3>Tulip nhập khẩu – Vẻ đẹp thanh khiết</h3><p>Những đóa tulip trắng, hồng phấn hay vàng bơ chỉ cần phối tối giản với giấy gói kem mờ đã tạo nên món quà vô cùng trang nhã.</p><figure><img src=\"uploads/products/flower-stands/PRD004/main.webp\" alt=\"Thiết kế hoa pastel theo mùa\"></figure><h3>Cúc mẫu đơn – Bông tròn viên mãn</h3><p>Đường kính bông lớn, cánh xếp tầng dày dặn giúp cúc mẫu đơn dễ dàng trở thành điểm nhấn trung tâm trong các giỏ hoa tặng đối tác và gia đình.</p>',
 NULL, 'published', 0, '2026-11-18 16:00:00'),

(6, 6, 'Xu Hướng Quà Tặng Hoa Tối Giản: Hộp Mica Trong Suốt & Bó Hoa Kem Pastel', 'xu-huong-qua-tang-hoa-toi-gian', 'uploads/products/bouquets/PRD005/main.webp',
 'Thay cho phong cách phối quá nhiều màu rực, xu hướng quà tặng 2026 ưa chuộng bảng màu trắng kem – hồng phấn – champagne gold tối giản mà tinh tế.',
 '<p>Người yêu hoa hiện đại ngày càng đề cao sự <strong>tinh giản, thoáng mắt và tôn vinh dáng hoa tự nhiên</strong>. Ba xu hướng nổi bật nhất tại Bloomora năm nay gồm:</p><h3>1. Bảng màu Ivory – Soft Pink – Champagne</h3><p>Sự kết hợp giữa hoa trắng kem, hồng phấn nhạt và giấy gói ánh đồng nhẹ tạo cảm giác sang trọng, phù hợp mọi không gian văn phòng lẫn căn hộ tối giản.</p><h3>2. Hộp hoa Mica trong suốt sang trọng</h3><p>Thiết kế hộp mica giúp nhìn trọn vẹn kết cấu bông hoa từ mọi góc độ, chống gió bụi khi di chuyển và giữ ẩm cực tốt.</p><h3>3. Thiệp viết tay tối giản kèm QR lời chúc</h3><p>Một tấm thiệp kem giấy mỹ thuật in chữ thanh mảnh giúp món quà hoa trở thành kỷ vật đáng nhớ cho người nhận.</p>',
 NULL, 'published', 0, '2026-11-15 11:20:00');
